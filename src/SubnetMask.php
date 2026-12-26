<?php

declare(strict_types=1);

namespace IPv4;

use IPv4\Internal\Assert;
use IPv4\Internal\Platform;

/**
 * Immutable value object representing an IPv4 subnet mask.
 *
 * A subnet mask defines the network portion of an IP address. It consists of
 * contiguous 1-bits from the left (network bits) followed by 0-bits (host bits).
 *
 * Examples:
 *   /24 → 255.255.255.0 (24 network bits, 8 host bits)
 *   /16 → 255.255.0.0   (16 network bits, 16 host bits)
 *   /8  → 255.0.0.0     (8 network bits, 24 host bits)
 */
final class SubnetMask implements Mask
{
    use Formattable;

    private readonly int $maskBits;

    /**
     * Create a subnet mask from a CIDR prefix.
     *
     * @param int $prefix CIDR prefix length (0-32)
     *
     * @throws \InvalidArgumentException If prefix is not 0-32
     * @throws \RuntimeException If running on 32-bit PHP
     */
    public function __construct(private readonly int $prefix)
    {
        Platform::ensure64Bit();

        if ($prefix < 0 || $prefix > 32) {
            throw new \InvalidArgumentException(
                "Prefix must be between 0 and 32, got {$prefix}"
            );
        }

        $this->maskBits = (0xFFFFFFFF << (32 - $prefix)) & 0xFFFFFFFF;
    }

    /**
     * Create a subnet mask from dotted-quad notation.
     *
     * @param string|SubnetMask $subnetMask Subnet mask in dotted quad notation (e.g., "255.255.255.0"), or a SubnetMask
     *
     * @return self The given object itself if it is already a SubnetMask
     *
     * @throws \InvalidArgumentException If the mask is not a dotted quad or is non-contiguous
     * @throws \RuntimeException If running on 32-bit PHP
     * @throws \TypeError If given a WildcardMask or any other Mask implementation
     */
    public static function fromString(string|Mask $subnetMask): self
    {
        if ($subnetMask instanceof self) {
            return $subnetMask;
        }

        // Typed string|Mask so a WildcardMask arrives as an object and is rejected: coercive typing mode would
        // otherwise cast it to its dotted quad, which at /0 and /32 is the SubnetMask of the opposite prefix
        if ($subnetMask instanceof Mask) {
            throw new \TypeError(\sprintf(
                '%s(): Argument #1 ($subnetMask) must be of type %s|string, %s given',
                __METHOD__,
                self::class,
                \get_debug_type($subnetMask)
            ));
        }

        try {
            $maskInt = (new IPAddress($subnetMask))->asInteger();
        } catch (\InvalidArgumentException $e) {
            throw new \InvalidArgumentException(
                "Invalid subnet mask format: '" . Assert::excerpt($subnetMask) . "'",
                0,
                $e
            );
        }

        $inverted = ~$maskInt & 0xFFFFFFFF;
        if (($inverted & ($inverted + 1)) !== 0) {
            throw new \InvalidArgumentException(
                "Invalid subnet mask: non-contiguous mask '{$subnetMask}'"
            );
        }

        return new self(\substr_count(\decbin($maskInt), '1'));
    }

    /**
     * Get the CIDR prefix length.
     *
     * @return int Prefix (0-32)
     */
    public function prefix(): int
    {
        return $this->prefix;
    }

    /**
     * Get the corresponding wildcard mask.
     *
     * @return WildcardMask
     */
    public function wildcardMask(): WildcardMask
    {
        return new WildcardMask($this->prefix);
    }

    /**
     * Check equality with another subnet mask.
     *
     * @param self $other
     *
     * @return bool
     */
    public function equals(self $other): bool
    {
        return $this->prefix === $other->prefix;
    }

    /**
     * Get as 32-bit integer.
     *
     * @return int e.g., 4294967040
     */
    public function asInteger(): int
    {
        return $this->maskBits;
    }
}
