<?php

declare(strict_types=1);

namespace IPv4;

use IPv4\Internal\Assert;
use IPv4\Internal\IPv4;
use IPv4\Internal\SubnetReport;

/**
 * Immutable representation of an IPv4 subnet.
 *
 * Given an IP address and CIDR prefix (e.g., 192.168.1.100/24), provides comprehensive
 * subnet information including masks, network addresses, IP ranges, and classification.
 *
 * Key capabilities:
 *  - Network calculations (subnet mask, wildcard, broadcast, usable ranges)
 *  - IP address type detection (private, public, loopback, multicast, etc.)
 *  - Network analysis (overlap detection, containment checking)
 *  - Subnet operations (splitting, navigation, exclusion)
 *
 * Special handling per RFC 3021:
 *  - /32: Single host network (min/max host same as IP address)
 *  - /31: Point-to-point link (both addresses usable, no broadcast/network overhead)
 *
 * @link https://datatracker.ietf.org/doc/html/rfc3021
 */
final class Subnet implements \JsonSerializable, \Stringable
{
    private readonly IPAddress $ip;
    private readonly SubnetMask $mask;

    /**
     * Create a subnet from an IP address and CIDR prefix.
     *
     * @param string|IPAddress $ipAddress   IP address in dotted quad notation, or an IPAddress
     * @param int              $networkSize CIDR prefix (0-32)
     *
     * @throws \InvalidArgumentException If IP address or network size is invalid
     */
    public function __construct(
        string|IPAddress $ipAddress,
        private readonly int $networkSize,
    ) {
        if ($networkSize < 0 || $networkSize > 32) {
            throw new \InvalidArgumentException(
                "Network size must be between 0 and 32, got {$networkSize}"
            );
        }

        $this->ip = $ipAddress instanceof IPAddress ? $ipAddress : new IPAddress($ipAddress);
        $this->mask = new SubnetMask($networkSize);
    }

    /**
     * Create a subnet from CIDR notation.
     *
     * @param string $cidr CIDR notation (e.g., "192.168.1.100/24")
     *
     * @return self
     *
     * @throws \InvalidArgumentException If CIDR format is invalid
     */
    public static function fromCidr(string $cidr): self
    {
        // Quote at most an excerpt of the input: messages that repeated it whole held extra full-size copies
        if (!\str_contains($cidr, '/')) {
            throw new \InvalidArgumentException(
                "Invalid CIDR notation: missing '/' in '" . Assert::excerpt($cidr) . "'"
            );
        }

        // Limit the split: a third part already proves a second '/', and an unbounded explode() of input made of
        // slashes allocates an array many times the input's size before the count check can reject it
        $parts = \explode('/', $cidr, 3);

        if (\count($parts) !== 2) {
            throw new \InvalidArgumentException(
                "Invalid CIDR notation: multiple '/' found in '" . Assert::excerpt($cidr) . "'"
            );
        }

        [$ipAddress, $prefix] = $parts;

        // Leading zeros are rejected to match IPAddress, which refuses them as octal-ambiguous. Scanning from an
        // offset avoids copying a long prefix to strip its sign
        $signLength = \str_starts_with($prefix, '-') ? 1 : 0;
        $digitCount = \strlen($prefix) - $signLength;

        if (
            $digitCount === 0
            || \strspn($prefix, '0123456789', $signLength) !== $digitCount
            || ($digitCount > 1 && $prefix[$signLength] === '0')
        ) {
            throw new \InvalidArgumentException(
                "Invalid CIDR notation: prefix must be an integer in '" . Assert::excerpt($cidr) . "'"
            );
        }

        // Check the sign and length before casting: (int) clamps a long prefix to PHP_INT_MAX, but one beyond float
        // range (e.g., 309 nines) overflows to INF, which casts to 0; with leading zeros rejected, a valid prefix
        // has at most two digits
        if ($signLength !== 0 || $digitCount > 2 || (int) $prefix > 32) {
            throw new \InvalidArgumentException(
                "Invalid CIDR notation: prefix must be between 0 and 32 in '" . Assert::excerpt($cidr) . "'"
            );
        }

        return new self($ipAddress, (int) $prefix);
    }

    /**
     * Create a subnet from CIDR notation, rejecting input addresses with host bits set.
     *
     * @param string $cidr Network CIDR notation (e.g., "192.168.1.0/24")
     *
     * @return self
     *
     * @throws \InvalidArgumentException If CIDR format is invalid or the input address is not aligned
     */
    public static function fromNetworkCidr(string $cidr): self
    {
        $subnet = self::fromCidr($cidr);

        if (!$subnet->isNetworkAddress()) {
            throw new \InvalidArgumentException("Invalid network CIDR: host bits are set in '{$cidr}'");
        }

        return $subnet;
    }

    /* ==================== *
     * CORE IDENTITY
     * ==================== */

    /**
     * Get the input IP address.
     *
     * @return IPAddress
     */
    public function ipAddress(): IPAddress
    {
        return $this->ip;
    }

    /**
     * Check whether the original input IP is the subnet's network address.
     *
     * @return bool
     */
    public function isNetworkAddress(): bool
    {
        return $this->ip->asInteger() === $this->networkAddressInt();
    }

    /**
     * Get the CIDR prefix (network size).
     *
     * @return int
     */
    public function networkSize(): int
    {
        return $this->networkSize;
    }

    /**
     * Get the CIDR notation.
     *
     * Note: Returns the input IP with prefix. For canonical form suitable for
     * string comparisons, use networkCidr() or a string cast instead.
     *
     * @return string e.g., "192.168.1.100/24"
     */
    public function cidr(): string
    {
        return (string) $this->ip . '/' . $this->networkSize;
    }

    /**
     * Get the canonical CIDR notation using the network address.
     *
     * This always returns the network address with prefix, making it suitable
     * for string comparisons and serialization where equal subnets should have
     * identical string representations.
     *
     * @return string e.g., "192.168.1.0/24"
     */
    public function networkCidr(): string
    {
        return \long2ip($this->networkAddressInt()) . '/' . $this->networkSize;
    }

    /* ==================== *
     * NETWORK ADDRESSES
     * ==================== */

    /**
     * Get the network address (first IP in subnet).
     *
     * @return IPAddress
     */
    public function networkAddress(): IPAddress
    {
        return IPAddress::fromInteger($this->networkAddressInt());
    }

    /**
     * Get the broadcast address (last IP in subnet).
     *
     * @return IPAddress
     */
    public function broadcastAddress(): IPAddress
    {
        return IPAddress::fromInteger($this->broadcastAddressInt());
    }

    /**
     * Get the minimum host address.
     *
     * For /32: Returns the IP itself (single host).
     * For /31: Returns the network address (RFC 3021 point-to-point).
     * For others: Returns network address + 1.
     *
     * @return IPAddress
     */
    public function minHost(): IPAddress
    {
        if ($this->networkSize === 32) {
            return $this->ip;
        }

        if ($this->networkSize === 31) {
            return $this->networkAddress();
        }

        return IPAddress::fromInteger($this->networkAddressInt() + 1);
    }

    /**
     * Get the maximum host address.
     *
     * For /32: Returns the IP itself (single host).
     * For /31: Returns the broadcast address (RFC 3021 point-to-point).
     * For others: Returns broadcast address - 1.
     *
     * @return IPAddress
     */
    public function maxHost(): IPAddress
    {
        if ($this->networkSize === 32) {
            return $this->ip;
        }

        if ($this->networkSize === 31) {
            return $this->broadcastAddress();
        }

        return IPAddress::fromInteger($this->broadcastAddressInt() - 1);
    }

    /* ==================== *
     * MASKS
     * ==================== */

    /**
     * Get the subnet mask.
     *
     * @return SubnetMask
     */
    public function mask(): SubnetMask
    {
        return $this->mask;
    }

    /**
     * Get the wildcard mask.
     *
     * @return WildcardMask
     */
    public function wildcardMask(): WildcardMask
    {
        return new WildcardMask($this->networkSize);
    }

    /* ==================== *
     * PORTIONS
     * ==================== */

    /**
     * Get the network portion of the input IP.
     *
     * @return IPAddress
     */
    public function networkPortion(): IPAddress
    {
        return $this->networkAddress();
    }

    /**
     * Get the host portion of the input IP.
     *
     * @return IPAddress
     */
    public function hostPortion(): IPAddress
    {
        $hostBits = $this->ip->asInteger() & (~$this->mask->asInteger() & 0xFFFFFFFF);

        return IPAddress::fromInteger($hostBits);
    }

    /* ==================== *
     * RANGES
     * ==================== */

    /**
     * Get the full address range (network to broadcast).
     *
     * @return IPRange
     */
    public function addressRange(): IPRange
    {
        return new IPRange($this->networkAddress(), $this->broadcastAddress());
    }

    /**
     * Get the usable host range.
     *
     * @return IPRange
     */
    public function hostRange(): IPRange
    {
        return new IPRange($this->minHost(), $this->maxHost());
    }

    /* ==================== *
     * COUNTS
     * ==================== */

    /**
     * Get the total number of IP addresses in the subnet.
     *
     * @return int
     */
    public function addressCount(): int
    {
        return 1 << (32 - $this->networkSize);
    }

    /**
     * Get the number of usable host addresses.
     *
     * For /32: Returns 1 (single host).
     * For /31: Returns 2 (RFC 3021 point-to-point).
     * For others: Returns total - 2 (excluding network and broadcast).
     *
     * @return int
     */
    public function hostCount(): int
    {
        if ($this->networkSize === 32) {
            return 1;
        }

        if ($this->networkSize === 31) {
            return 2;
        }

        return $this->addressCount() - 2;
    }

    /* ==================== *
     * CLASSIFICATION
     *
     * These classify the input IP address only, not the whole block. A block that
     * straddles a range boundary is classified by whichever side the input IP is on:
     * 10.0.0.0/7 is private, but it also spans the public 11.0.0.0/8. To check a
     * whole block, test it against the range with isContainedIn() or overlaps().
     * ==================== */

    /**
     * Check if the IP address is in a private range.
     *
     * Classifies the input IP only; see the note above on blocks that straddle ranges.
     *
     * @return bool
     */
    public function isPrivate(): bool
    {
        return $this->ip->isPrivate();
    }

    /**
     * Check if the IP address is public: not in any of the special-purpose ranges recognized by this library.
     *
     * Classifies the input IP only; see the note above on blocks that straddle ranges.
     *
     * @return bool
     */
    public function isPublic(): bool
    {
        return $this->ip->isPublic();
    }

    /**
     * Check if the IP address is loopback.
     *
     * @return bool
     */
    public function isLoopback(): bool
    {
        return $this->ip->isLoopback();
    }

    /**
     * Check if the IP address is link-local.
     *
     * @return bool
     */
    public function isLinkLocal(): bool
    {
        return $this->ip->isLinkLocal();
    }

    /**
     * Check if the IP address is multicast.
     *
     * @return bool
     */
    public function isMulticast(): bool
    {
        return $this->ip->isMulticast();
    }

    /**
     * Check if the IP address is Carrier-Grade NAT.
     *
     * @return bool
     */
    public function isCarrierGradeNat(): bool
    {
        return $this->ip->isCarrierGradeNat();
    }

    /**
     * Check if the IP address is reserved for documentation.
     *
     * @return bool
     */
    public function isDocumentation(): bool
    {
        return $this->ip->isDocumentation();
    }

    /**
     * Check if the IP address is reserved for benchmarking.
     *
     * @return bool
     */
    public function isBenchmarking(): bool
    {
        return $this->ip->isBenchmarking();
    }

    /**
     * Check if the IP address is reserved.
     *
     * @return bool
     */
    public function isReserved(): bool
    {
        return $this->ip->isReserved();
    }

    /**
     * Check if the IP address is the limited broadcast.
     *
     * @return bool
     */
    public function isLimitedBroadcast(): bool
    {
        return $this->ip->isLimitedBroadcast();
    }

    /**
     * Check if the IP address is in the "this" network.
     *
     * @return bool
     */
    public function isThisNetwork(): bool
    {
        return $this->ip->isThisNetwork();
    }

    /**
     * Check if the IP address is reserved for IETF protocol assignments.
     *
     * @return bool
     */
    public function isIetfProtocol(): bool
    {
        return $this->ip->isIetfProtocol();
    }

    /**
     * Check if the IP address is in the deprecated 6to4 relay range.
     *
     * @return bool
     */
    public function is6to4Relay(): bool
    {
        return $this->ip->is6to4Relay();
    }

    /**
     * Check if the IP address is in an IANA Special-Purpose Address Registry range.
     *
     * @return bool
     */
    public function isIanaReserved(): bool
    {
        return $this->ip->isIanaReserved();
    }

    /**
     * Check if the IP address is eligible for global unicast forwarding under IANA address policy.
     *
     * Classifies the input IP only; see the note above on blocks that straddle ranges.
     * A true result does not mean every address in the block is globally reachable.
     *
     * @return bool
     */
    public function isGloballyReachable(): bool
    {
        return $this->ip->isGloballyReachable();
    }

    /**
     * Get the address type classification.
     *
     * @return AddressType
     */
    public function addressType(): AddressType
    {
        return $this->ip->addressType();
    }

    /* ==================== *
     * NETWORK CLASS
     * ==================== */

    /**
     * Get the legacy network class.
     *
     * @return NetworkClass
     */
    public function networkClass(): NetworkClass
    {
        return $this->ip->networkClass();
    }

    /**
     * Get the default classful mask for this IP's class.
     *
     * @return string|null Dotted quad mask, or null for Class D/E
     */
    public function defaultClassMask(): ?string
    {
        return $this->ip->networkClass()->getDefaultMask();
    }

    /**
     * Get the default classful prefix for this IP's class.
     *
     * @return int|null CIDR prefix, or null for Class D/E
     */
    public function defaultClassPrefix(): ?int
    {
        return $this->ip->networkClass()->getDefaultPrefix();
    }

    /**
     * Check if the subnet uses the classful default mask.
     *
     * @return bool
     */
    public function isClassful(): bool
    {
        $defaultPrefix = $this->defaultClassPrefix();

        return $defaultPrefix !== null && $this->networkSize === $defaultPrefix;
    }

    /* ==================== *
     * UTILIZATION
     * ==================== */

    /**
     * Get the percentage of addresses that are usable hosts.
     *
     * @return float Percentage (0.0 to 100.0)
     */
    public function usableHostPercentage(): float
    {
        return ((float) $this->hostCount() / (float) $this->addressCount()) * 100.0;
    }

    /**
     * Get the number of addresses not usable as hosts.
     *
     * @return int
     */
    public function unusableAddressCount(): int
    {
        return $this->addressCount() - $this->hostCount();
    }

    /**
     * Calculate utilization for a given host requirement.
     *
     * @param int $requiredHosts Number of hosts needed
     *
     * @return float Percentage (can exceed 100% if insufficient)
     *
     * @throws \InvalidArgumentException If requiredHosts is negative
     */
    public function utilizationFor(int $requiredHosts): float
    {
        if ($requiredHosts < 0) {
            throw new \InvalidArgumentException(
                'Required hosts cannot be negative'
            );
        }

        return ((float) $requiredHosts / (float) $this->hostCount()) * 100.0;
    }

    /**
     * Get wasted addresses for a given host requirement.
     *
     * @param int $requiredHosts Number of hosts needed
     *
     * @return int Unused addresses (negative if insufficient)
     *
     * @throws \InvalidArgumentException If requiredHosts is negative
     */
    public function wastedAddressesFor(int $requiredHosts): int
    {
        if ($requiredHosts < 0) {
            throw new \InvalidArgumentException(
                'Required hosts cannot be negative'
            );
        }

        return $this->hostCount() - $requiredHosts;
    }

    /* ==================== *
     * OPERATIONS
     * ==================== */

    /**
     * Split the subnet into smaller subnets.
     *
     * Returns 2^(newPrefix - prefix) subnets; use splitIterator() for large splits.
     *
     * @param int $newPrefix New CIDR prefix (must be larger than current)
     *
     * @return self[]
     *
     * @throws \InvalidArgumentException If newPrefix is invalid
     */
    public function split(int $newPrefix): array
    {
        return \iterator_to_array($this->splitIterator($newPrefix), false);
    }

    /**
     * Lazily split the subnet into smaller subnets, one at a time.
     *
     * @param int $newPrefix New CIDR prefix (must be larger than current)
     *
     * @return \Generator<int, self>
     *
     * @throws \InvalidArgumentException If newPrefix is invalid (thrown on call, not on first iteration)
     */
    public function splitIterator(int $newPrefix): \Generator
    {
        $this->validateChildPrefix($newPrefix);

        return $this->generateSplit($newPrefix);
    }

    /**
     * Get a child subnet by zero-based index in ascending network order.
     *
     * Returns a canonical child in O(1) time and additional space, even when the
     * parent has host bits set. Validates the prefix before checking the index.
     *
     * @param int $newPrefix New CIDR prefix (strictly larger than current, at most 32)
     * @param int $index     Index from 0 to 2^(newPrefix - networkSize) - 1
     *
     * @return self
     *
     * @throws \InvalidArgumentException If newPrefix is invalid
     * @throws \OutOfRangeException If index is negative or outside the child count
     */
    public function subnetAt(int $newPrefix, int $index): self
    {
        $this->validateChildPrefix($newPrefix);

        $childCount = 1 << ($newPrefix - $this->networkSize);
        if ($index < 0 || $index >= $childCount) {
            throw new \OutOfRangeException("Subnet index {$index} is outside the child count ({$childCount})");
        }

        $childSize = 1 << (32 - $newPrefix);
        $childStart = $this->networkAddressInt() + $index * $childSize;

        return new self(IPAddress::fromInteger($childStart), $newPrefix);
    }

    /**
     * Get the enclosing supernet at a shorter or equal prefix.
     *
     * Returns a canonical block whose input IP is the network address, even when
     * this subnet's input IP has host bits set. An equal prefix returns the canonical
     * form of this block, so the result always contains this subnet.
     *
     * @param int $prefix Supernet CIDR prefix (0 to the current network size)
     *
     * @return self
     *
     * @throws \InvalidArgumentException If prefix is negative or larger than the current network size
     */
    public function supernet(int $prefix): self
    {
        if ($prefix < 0 || $prefix > $this->networkSize) {
            throw new \InvalidArgumentException(
                "Supernet prefix must be between 0 and {$this->networkSize}, got {$prefix}"
            );
        }

        return new self((new self($this->ip, $prefix))->networkAddress(), $prefix);
    }

    /**
     * Check if this subnet fully contains another subnet.
     *
     * @param self $other
     *
     * @return bool
     */
    public function contains(self $other): bool
    {
        $thisStart = $this->networkAddressInt();
        $thisEnd = $this->broadcastAddressInt();
        $otherStart = $other->networkAddressInt();
        $otherEnd = $other->broadcastAddressInt();

        return $thisStart <= $otherStart && $thisEnd >= $otherEnd;
    }

    /**
     * Check if this subnet is fully contained within another subnet.
     *
     * @param self $other
     *
     * @return bool
     */
    public function isContainedIn(self $other): bool
    {
        return $other->contains($this);
    }

    /**
     * Check if this subnet overlaps with another subnet.
     *
     * @param self $other
     *
     * @return bool
     */
    public function overlaps(self $other): bool
    {
        $thisStart = $this->networkAddressInt();
        $thisEnd = $this->broadcastAddressInt();
        $otherStart = $other->networkAddressInt();
        $otherEnd = $other->broadcastAddressInt();

        return $thisStart <= $otherEnd && $otherStart <= $thisEnd;
    }

    /**
     * Check whether two disjoint subnet intervals touch, regardless of prefix length.
     *
     * Adjacency is symmetric and does not imply the blocks can aggregate.
     *
     * @param self $other
     *
     * @return bool
     */
    public function isAdjacent(self $other): bool
    {
        return $this->broadcastAddressInt() + 1 === $other->networkAddressInt()
            || $other->broadcastAddressInt() + 1 === $this->networkAddressInt();
    }

    /**
     * Return the canonical narrower block shared by two subnets, or null when disjoint.
     *
     * Equal networks also produce a result whose input IP is the network address.
     *
     * @param self $other
     *
     * @return self|null
     */
    public function intersection(self $other): ?self
    {
        if (!$this->overlaps($other)) {
            return null;
        }

        $narrower = $this->networkSize >= $other->networkSize ? $this : $other;

        return new self($narrower->networkAddress(), $narrower->networkSize);
    }

    /**
     * Exclude a subnet from this subnet.
     *
     * @param self $exclude Subnet to exclude
     *
     * @return self[] Remaining subnets
     */
    public function exclude(self $exclude): array
    {
        return $this->excludeAll([$exclude]);
    }

    /**
     * Exclude multiple subnets from this subnet.
     *
     * Exclusions may overlap, repeat, or extend beyond this subnet. The remaining space is
     * returned in ascending address order as the fewest aligned CIDR blocks that cover it.
     *
     * @param self[] $excludes Subnets to exclude
     *
     * @return self[] Remaining subnets
     *
     * @throws \InvalidArgumentException If any element is not a Subnet
     */
    public function excludeAll(array $excludes): array
    {
        return Subnets::difference([$this], $excludes);
    }

    /* ==================== *
     * NAVIGATION
     * ==================== */

    /**
     * Get the next subnet of the same size.
     *
     * @return self
     *
     * @throws \RuntimeException If next subnet exceeds IPv4 range
     */
    public function next(): self
    {
        $addressCount = $this->addressCount();
        $currentStart = $this->networkAddressInt();
        $nextStart = $currentStart + $addressCount;

        $maxValid = IPv4::MAX_ADDRESS;
        if ($nextStart + $addressCount - 1 > $maxValid) {
            throw new \RuntimeException(
                'Next subnet would exceed valid IPv4 address range'
            );
        }

        return new self(IPAddress::fromInteger($nextStart), $this->networkSize);
    }

    /**
     * Get the previous subnet of the same size.
     *
     * @return self
     *
     * @throws \RuntimeException If previous subnet is below 0.0.0.0
     */
    public function previous(): self
    {
        $addressCount = $this->addressCount();
        $currentStart = $this->networkAddressInt();

        if ($currentStart < $addressCount) {
            throw new \RuntimeException(
                'Previous subnet would be below valid IPv4 address range'
            );
        }

        $previousStart = $currentStart - $addressCount;

        return new self(IPAddress::fromInteger($previousStart), $this->networkSize);
    }

    /**
     * Get multiple adjacent subnets.
     *
     * Returns |count| subnets; use adjacentIterator() for large counts.
     *
     * @param int $count Number of subnets (positive = forward, negative = backward)
     *
     * @return self[]
     *
     * @throws \RuntimeException If the requested subnets exceed the IPv4 range
     */
    public function adjacent(int $count): array
    {
        return \iterator_to_array($this->adjacentIterator($count), false);
    }

    /**
     * Lazily get multiple adjacent subnets, one at a time.
     *
     * @param int $count Number of subnets (positive = forward, negative = backward)
     *
     * @return \Generator<int, self>
     *
     * @throws \RuntimeException If the requested subnets exceed the IPv4 range (thrown on call, not on first iteration)
     */
    public function adjacentIterator(int $count): \Generator
    {
        // Check bounds before generating anything, so an impossible count fails fast instead of on the way to the boundary.
        $addressCount = $this->addressCount();
        if ($count > 0) {
            $available = \intdiv(IPv4::MAX_ADDRESS - $this->broadcastAddressInt(), $addressCount);
            if ($count > $available) {
                throw new \RuntimeException(
                    'Next subnet would exceed valid IPv4 address range'
                );
            }
        } elseif ($count < 0) {
            $available = \intdiv($this->networkAddressInt(), $addressCount);
            if ($count < -$available) {
                throw new \RuntimeException(
                    'Previous subnet would be below valid IPv4 address range'
                );
            }
        }

        return $this->generateAdjacent($count);
    }

    /* ==================== *
     * MEMBERSHIP
     * ==================== */

    /**
     * Check if an IP address is within this subnet.
     *
     * @param string|IPAddress $ip
     *
     * @return bool
     *
     * @throws \InvalidArgumentException If $ip is a string that is not a valid IPv4 address
     */
    public function containsIP(string|IPAddress $ip): bool
    {
        if (\is_string($ip)) {
            $ip = new IPAddress($ip);
        }

        return ($ip->asInteger() & $this->mask->asInteger()) === $this->networkAddressInt();
    }

    /* ==================== *
     * COMPARISON
     * ==================== */

    /**
     * Check equality with another subnet.
     *
     * Two subnets are equal if they have the same network address and prefix.
     *
     * @param self $other
     *
     * @return bool
     */
    public function equals(self $other): bool
    {
        return $this->networkAddressInt() === $other->networkAddressInt()
            && $this->networkSize === $other->networkSize;
    }

    /**
     * Compare by network address, then ascending prefix (broader networks first at equal starts).
     *
     * @param self $other
     *
     * @return int -1, 0 or 1; zero agrees with equals(), regardless of input host bits
     */
    public function compare(self $other): int
    {
        $networkOrder = $this->networkAddressInt() <=> $other->networkAddressInt();

        return $networkOrder !== 0 ? $networkOrder : $this->networkSize <=> $other->networkSize;
    }

    /* ==================== *
     * OUTPUT
     * ==================== */

    /**
     * Get the reverse DNS (ARPA) domain for the input IP address.
     *
     * For the network address's ARPA domain, use networkAddress()->arpaDomain().
     *
     * @return string e.g., "203.112.168.192.in-addr.arpa" for 192.168.112.203/23
     */
    public function arpaDomain(): string
    {
        return $this->ip->arpaDomain();
    }

    /**
     * Get the reverse DNS zone origins that exactly cover this network.
     *
     * Returns the smallest set of octet-aligned in-addr.arpa zones covering the
     * network, in ascending network order, without trailing dots. Prefixes off an
     * octet boundary split to the next one: a /20 yields sixteen /24 zones and a
     * /25 yields 128 /32 zones, never the enclosing /24. Input host bits are ignored.
     *
     * @return list<string> e.g., ["1.168.192.in-addr.arpa"] for 192.168.1.50/24
     */
    public function reverseZones(): array
    {
        $zonePrefix = 8 * \intdiv($this->networkSize + 7, 8);
        $zones = $zonePrefix > $this->networkSize
            ? $this->generateSplit($zonePrefix)
            : [$this];

        $origins = [];
        foreach ($zones as $zone) {
            $origins[] = $this->reverseZoneOrigin($zone->networkAddressInt(), $zonePrefix);
        }

        return $origins;
    }

    /**
     * Get RFC 2317 classless reverse-DNS delegation data for a /25–/32 network.
     *
     * Returns the enclosing /24 parent zone, the child zone origin, and one parent-zone
     * CNAME per address (network and broadcast included). Input host bits are ignored.
     *
     * @param string|null $childLabel Single nonnumeric label of 1-63 letters, digits or hyphens,
     *                                beginning and ending with a letter or digit; defaults to
     *                                "startLastOctet-endLastOctet", e.g., "64-127"
     *
     * @return ReverseDnsDelegation e.g., child zone "64-127.2.0.192.in-addr.arpa" for 192.0.2.64/26
     *
     * @throws \InvalidArgumentException If the prefix is /0–/24 or the label is invalid
     *
     * @link https://www.rfc-editor.org/rfc/rfc2317
     */
    public function classlessDelegation(?string $childLabel = null): ReverseDnsDelegation
    {
        return new ReverseDnsDelegation($this, $childLabel);
    }

    /**
     * Get subnet data as an associative array.
     *
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return SubnetReport::createArray($this);
    }

    /**
     * Get subnet data as JSON.
     *
     * @return string
     *
     * @throws \JsonException
     */
    public function toJson(): string
    {
        return SubnetReport::createJson($this);
    }

    /**
     * Get a printable report.
     *
     * @return string
     */
    public function toPrintable(): string
    {
        return SubnetReport::createPrintable($this);
    }

    /**
     * String representation (canonical CIDR notation using the network address).
     *
     * Equal subnets have identical string forms, matching equals() and the reports.
     * Use cidr() for the input IP with prefix.
     *
     * @return string e.g., "192.168.1.0/24"
     */
    public function __toString(): string
    {
        return $this->networkCidr();
    }

    /**
     * JSON serialization.
     *
     * @return array<string, mixed>
     */
    public function jsonSerialize(): array
    {
        return $this->toArray();
    }

    /* ==================== *
     * PRIVATE HELPERS
     * ==================== */

    /**
     * Validate a prefix for splitting or indexed child lookup.
     *
     * @param int $newPrefix
     *
     * @throws \InvalidArgumentException If newPrefix is invalid
     */
    private function validateChildPrefix(int $newPrefix): void
    {
        if ($newPrefix <= $this->networkSize) {
            throw new \InvalidArgumentException(
                "New prefix must be larger than current prefix ({$this->networkSize})"
            );
        }

        if ($newPrefix > 32) {
            throw new \InvalidArgumentException(
                'New prefix cannot exceed 32'
            );
        }
    }

    /**
     * Generate the subnets of a split whose prefix has already been validated.
     *
     * @param int $newPrefix
     *
     * @return \Generator<int, self>
     */
    private function generateSplit(int $newPrefix): \Generator
    {
        $networkInt = $this->networkAddressInt();
        $addressCount = 1 << (32 - $newPrefix);
        $numSubnets = 1 << ($newPrefix - $this->networkSize);

        for ($i = 0; $i < $numSubnets; $i++) {
            yield new self(IPAddress::fromInteger($networkInt + ($i * $addressCount)), $newPrefix);
        }
    }

    /**
     * Format the reverse-zone origin for an octet-aligned network.
     *
     * @param int $networkInt Network address as an integer
     * @param int $prefix     Prefix length, a multiple of 8
     *
     * @return string e.g., "1.168.192.in-addr.arpa" for 192.168.1.0 and 24
     */
    private function reverseZoneOrigin(int $networkInt, int $prefix): string
    {
        $labels = ['in-addr.arpa'];
        for ($shift = 24; $shift >= 32 - $prefix; $shift -= 8) {
            \array_unshift($labels, (string) (($networkInt >> $shift) & 0xFF));
        }

        return \implode('.', $labels);
    }

    /**
     * Generate the adjacent subnets for a count whose bounds have already been checked.
     *
     * @param int $count Number of subnets (positive = forward, negative = backward)
     *
     * @return \Generator<int, self>
     */
    private function generateAdjacent(int $count): \Generator
    {
        $networkInt = $this->networkAddressInt();
        $step = $count > 0 ? $this->addressCount() : -$this->addressCount();
        $numSubnets = \abs($count);

        for ($i = 1; $i <= $numSubnets; $i++) {
            yield new self(IPAddress::fromInteger($networkInt + ($i * $step)), $this->networkSize);
        }
    }

    /**
     * Get the network address as an integer for comparison.
     *
     * @return int
     */
    private function networkAddressInt(): int
    {
        return $this->ip->asInteger() & $this->mask->asInteger();
    }

    /**
     * Get the broadcast address as an integer for comparison.
     *
     * @return int
     */
    private function broadcastAddressInt(): int
    {
        return $this->networkAddressInt() | (~$this->mask->asInteger() & 0xFFFFFFFF);
    }
}
