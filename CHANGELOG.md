# IPv4 SubnetCalculator Change Log

## v5.3.1 - Unreleased

### Improvements
- **IANA special-purpose registry snapshot**: Refreshed to the registry last updated 2026-12-08, which adds a source reference to `192.0.0.8/32`; `isGloballyReachable()` results are unchanged

### Fixed
- **`SubnetAllocator` performance**: `allocate()` and `allocateByPrefix()` update the free space in place after each placement instead of recomputing it, so large allocations in fragmented free space (many scattered reservations) no longer slow down quadratically; plans and exception messages are unchanged
- **64-bit runtime check**. Like `IPAddress`, the `SubnetMask` and `WildcardMask` constructors throw `\RuntimeException` on 32-bit PHP before computing masks. Previously, `new WildcardMask(0)` could produce `-1`. `SubnetParser::optimalPrefixForHosts()` and `SubnetParser::fromHostCount()` now throw the same exception before performing host-count arithmetic.
- **`Subnet::fromCidr()` and `fromNetworkCidr()`**: Reject prefixes beyond float range (e.g., 309 nines) instead of accepting the CIDR as `0.0.0.0/0`; such prefixes overflowed to `INF`, which casts to `0`
- **`Subnet::fromCidr()` and `fromNetworkCidr()` memory use**: Reject input with many `/` separators by throwing `\InvalidArgumentException` without first splitting it at every `/`; an 8 MiB string of slashes previously allocated about 256 MiB and could exhaust `memory_limit` with a fatal error
- **Wrong mask type**: `SubnetParser::fromMask()`, `fromWildcardMask()`, `SubnetMask::fromString()` and `WildcardMask::fromString()` throw `\TypeError` when given the other kind of mask object (e.g., a `WildcardMask` to `fromMask()` or `SubnetMask::fromString()`) in any typing mode. Previously a caller without `strict_types`, or a callable invoked by `array_map()`, had the object cast to its dotted quad, so a `/32` mask silently produced a `/0` subnet and a `/0` mask a `/32`; other prefixes threw `\InvalidArgumentException` for a non-contiguous mask. Both `fromString()` methods now also accept a mask object of their own type under `strict_types`, as they already did without it
- **Exception messages for oversized input**: `Subnet::fromCidr()`, `fromNetworkCidr()`, the `IPAddress` constructor, `SubnetMask::fromString()`, `WildcardMask::fromString()`, `classlessDelegation()` child labels, `SubnetAllocator` requirement names and the array keys of invalid subnet lists quote at most the first 512 bytes of the input, cut at a UTF-8 character boundary and followed by `...`; previously they repeated the whole input, so a CIDR of many MiB could exhaust `memory_limit` with a fatal error instead of throwing

## v5.3.0 - 2026-11-09

### New Features
- **`SubnetAllocator::allocateByPrefix()`**: Allocates named subnets by CIDR prefix instead of host count, so blocks such as a `/30` link can be requested; mix both sizings with `SubnetParser::optimalPrefixForHosts()`
- **`IPRange` constructor**: Accepts dotted-quad strings as well as `IPAddress` objects for the start and end, in any combination
- **`IPRange::containsRange()`**: Checks whether another range lies entirely within the range
- **`IPRange::overlaps()`**: Checks whether two ranges share at least one address
- **`IPRange::intersection()`**: Returns the addresses two ranges share, or `null` if they are disjoint
- **`IPRange::isAdjacent()`**: Checks whether two disjoint ranges are contiguous
- **`IPAddress::compare()`**: Orders addresses by unsigned 32-bit integer value (`-1`, `0`, `1`), for use with `usort()`
- **`IPAddress::next()`**: Returns the following address, carrying across octet boundaries; throws `\RuntimeException` at `255.255.255.255`
- **`IPAddress::previous()`**: Returns the preceding address, carrying across octet boundaries; throws `\RuntimeException` at `0.0.0.0`
- **`Subnet::supernet()`**: Returns the canonical enclosing block at a shorter or equal prefix (e.g., `192.168.1.0/24` to `/16` gives `192.168.0.0/16`); throws `\InvalidArgumentException` for a prefix outside 0 to the current prefix
- **`Subnets::longestPrefixMatch()`**: Returns the most specific subnet in an array that contains an IP address, or `null` if none does; the matching element itself is returned, so `\array_search()` recovers its key
- **`WildcardMask::fromString()`**: Parses a dotted-quad wildcard mask (e.g., `0.0.0.255` to `/24`); throws `\InvalidArgumentException` for malformed or non-contiguous masks such as the ACL-only `0.0.255.0`
- **`SubnetParser::fromWildcardMask()`**: Creates a subnet from an IP address and a wildcard mask, as `fromMask()` does from a subnet mask; accepts strings or `IPAddress`/`WildcardMask` objects

### Fixed
- **JSON serialization**: `AllocationPlan` encodes as `allocations` (name => network CIDR), `reserved` and `remaining` (lists of network CIDRs), and `ReverseDnsDelegation` as `parent_zone`, `child_zone` and `cname_records` (owner => target), instead of `{}`

## v5.2.0 - 2026-11-07

### New Features
- **`SubnetAllocator::allocate()`**: Allocates named subnets sized by host count within a parent network, avoiding reserved blocks; returns an `AllocationPlan` of allocations, reservations and remaining free space
- **`Subnets::intersection()`, `difference()` and `covers()`**: Set operations on subnet collections: the minimal exact CIDR blocks shared by, or left between, two collections, and whether one contains every address of another
- **`Subnet::intersection()`**: Returns the smaller of two overlapping subnets, or `null` if they are disjoint
- **`Subnet::isAdjacent()`**: Checks whether two disjoint subnets are contiguous
- **`Subnet::compare()`**: Orders subnets by network address, then prefix (`-1`, `0`, `1`), for use with `usort()`
- **`Subnet::fromNetworkCidr()`**: Strict `fromCidr()` that throws if host bits are set (e.g., `10.0.0.5/24`); `fromCidr()` and the constructor stay permissive
- **`Subnet::isNetworkAddress()`**: Checks whether the input IP has no host bits set
- **`IPRange::toSubnets()`**: Converts a range to the smallest exact list of CIDR subnets
- **`IPRange::at()` and `indexOf()`**: Constant-time lookup of an address by zero-based index, and of an index by address
- **`Subnet::subnetAt()`**: Returns the child subnet at a zero-based index for a given prefix
- **`Subnet::reverseZones()`**: Returns the octet-aligned reverse DNS zones that exactly cover the network
- **`Subnet::classlessDelegation()`**: Returns RFC 2317 classless reverse-DNS delegation data for /25–/32 (parent zone, child zone and parent CNAME records) as a `ReverseDnsDelegation`
- **`IPAddress::isGloballyReachable()` and `Subnet::isGloballyReachable()`**: Check global reachability against the "Globally Reachable" column of a bundled copy of the IANA special-purpose registry; independent of `isPublic()`, which is unchanged

## v5.1.0 - 2026-10-25

### Breaking Changes
- **`Mask` interface**: Now extends `JsonSerializable`; custom implementations must provide `jsonSerialize()`
- **`Subnet::__toString()`**: Returns the canonical network CIDR (`networkCidr()`) instead of the input-IP CIDR (`cidr()`), so equal subnets have identical string forms and match the reports' `cidr` field

### New Features
- **`SubnetMask::fromString()`**: Creates a subnet mask from dotted-quad notation, rejecting malformed and non-contiguous masks
- **`Subnet::splitIterator()`**: Yields subnets lazily without building an array; validates prefixes on call
- **`Subnet::adjacentIterator()`**: Yields adjacent subnets lazily without building an array; checks bounds on call
- **`IPAddress` constructor**: Accepts an unsigned 32-bit integer as well as a dotted-quad string
- **`Subnet` constructor**: Accepts an `IPAddress` as well as a dotted-quad string
- **`SubnetParser`**: `fromMask()`, `fromRange()` and `fromHostCount()` accept `IPAddress` objects as well as dotted-quad strings, and `fromMask()` also accepts a `SubnetMask`

### Fixed
- **`Subnet::arpaDomain()`**: Returns the input IP's reverse DNS domain instead of the network address's
- **`Subnets::summarize()`**: Handles single-element arrays with any key
- **`Subnet::adjacent()`**: Rejects counts exceeding IPv4 bounds before allocating subnets
- **`192.88.99.2` classification**: The 6a44 relay anycast address (RFC 6751) is classified as `AddressType::IanaReserved` instead of `Deprecated6to4`; `is6to4Relay()` returns `false` and `isIanaReserved()` returns `true` for it
- **`IPAddress::fromInteger()`**: Throws `\InvalidArgumentException` for integers outside `0` to `4294967295` instead of wrapping
- **`Subnet::excludeAll()`**: Validates all elements up front, throwing `\InvalidArgumentException` with the offending index for non-`Subnet` values
- **Prefix and mask validation**: Rejects leading zeros in `Subnet::fromCidr()` prefixes and `SubnetParser::fromMask()` octets
- **JSON serialization**: `IPAddress`, `SubnetMask` and `WildcardMask` encode as dotted-quad strings, and `IPRange` as `start` and `end` addresses, instead of `{}`
- **`Subnet::toJson()`**: Leaves CIDR slashes unescaped; decoded values are unchanged
- **`Subnet::fromCidr()`**: Out-of-range prefixes report the input as typed, instead of a clamped integer for prefixes too large to fit in an int

### Improvements
- **Aggregation performance**: Faster containment removal and adjacent-block merging in `Subnets::aggregate()`
- **Exclusion performance**: `Subnet::excludeAll()` sorts and sweeps its exclusions in O(n log n) instead of re-excluding every remaining block per exclusion, which grew quadratically (2,000 host exclusions from a /16 drop from about 10 s to under 10 ms); results are unchanged
- **Performance**: Containment, overlap, equality, exclusion and `networkCidr()` (and so string casts) use integer arithmetic instead of reparsing addresses; `IPAddress::fromInteger()`, range iteration, splitting and aggregation build addresses from integers without string parsing
- **64-bit requirement**: Composer now enforces the existing 64-bit PHP requirement
- **PHP 8.5**: Added CI coverage

### Documentation
- **Examples and reference**: Corrected allocation examples, report output, migration guidance and API contracts; clarified `isPublic()` semantics; restricted the reverse-DNS zone example to /8, /16 and /24 zones, since longer prefixes need RFC 2317 classless delegation

## v5.0.0 - 2026-02-28

### Breaking Changes
- **PHP 8.1+ required**: Minimum PHP version increased from 7.2 to 8.1
- **64-bit PHP required**: The library now requires 64-bit PHP architecture. A runtime check throws `\RuntimeException` on 32-bit PHP.
- Interface updated and improved. See [migration guide](docs/migration-v4-to-v5.md) for details.

### New Features
- **Additional IP address classification methods**: New methods for identifying special-purpose IPv4 ranges per IANA registry:
  - `isIetfProtocol()`: Check if IP is reserved for IETF protocol assignments (`192.0.0.0/24`, RFC 6890)
  - `is6to4Relay()`: Check if IP is in the deprecated 6to4 anycast relay range (`192.88.99.0/24`, RFC 7526)
  - `isIanaReserved()`: Check if IP is in IANA reserved ranges not covered by other classification methods
  - Useful for strict IANA compliance, security validation, and accurate routing decisions

- **More accurate `isPublic()` classification**: The definition of "publicly routable" is now stricter, additionally excluding `isIetfProtocol()`, `is6to4Relay()`, and `isIanaReserved()` ranges that were previously misclassified as public

- **`networkCidr()` method**: Returns the canonical network CIDR notation based on the network address (e.g., `192.168.1.0/24` when input is `192.168.1.100/24`), distinct from `cidr()` which preserves the input IP
- **`addressRange()` and `hostRange()` methods**: Return `IPRange` objects for the full address range and usable host range respectively, enabling iteration and containment checks on the ranges directly
- **`addressType()` returns enum**: `addressType()` now returns a type-safe `AddressType` enum instead of a string, enabling exhaustive matching and IDE autocompletion
- **`equals()` method on `Subnet`**: Compare two subnets for network equivalence (same network address and prefix length)

### Documentation
- **API Reference**: Comprehensive enum documentation with usage patterns
- **Core Features**: Examples showing enum value access and type-safe comparisons
- **Advanced Features**: Updated network class examples with enum usage
- **Migration Guide**: Clear instructions for upgrading from v4.x (PHP 7.2-8.0) to v5.x (PHP 8.1+)
- **Version Support**: Updated with three-tier support (v5.x for PHP 8.1+, v4.x for PHP 7.2-8.0, v3.x for PHP 5.5-7.1)

## v4.4.0 - 2026-01-14

### New Features
- **CIDR aggregation and supernetting**: New factory methods for combining multiple subnets into larger summary routes:
  - `SubnetCalculatorFactory::aggregate()`: Combine contiguous subnets into the minimal set of larger CIDR blocks
  - `SubnetCalculatorFactory::summarize()`: Find the smallest single supernet that contains all input subnets
  - Automatically handles overlapping subnets, duplicates, and proper CIDR alignment
  - Returns optimally-sized CIDR blocks for efficient route summarization
  - Useful for BGP route aggregation, reducing routing table size, OSPF area design, and network planning

- **Subnet exclusion and difference operations**: New methods for calculating remaining address space after removing (excluding) subnets:
  - `exclude()`: Remove a single subnet from this subnet, returning the remaining address space as an array of optimally-sized CIDR blocks
  - `excludeAll()`: Remove multiple subnets from this subnet, applying exclusions sequentially
  - Returns minimal set of CIDR blocks covering the remaining space
  - Useful for IP address management (IPAM), reserving address ranges, carving out specific blocks from larger allocations, and network planning

- **Adjacent subnet navigation**: New methods for navigating to neighboring subnets of the same size:
  - `getNextSubnet()`: Get the immediately following subnet in IP address space
  - `getPreviousSubnet()`: Get the immediately preceding subnet in IP address space
  - `getAdjacentSubnets()`: Get multiple adjacent subnets in either direction (positive count for forward, negative for backward)

- **Optimal prefix calculation**: New utility method for calculating the smallest CIDR prefix that accommodates a given host count:
  - `SubnetCalculatorFactory::optimalPrefixForHosts()`: Calculate optimal prefix without creating a SubnetCalculator instance
  - Returns the smallest prefix (largest network) needed for the specified number of hosts
  - Useful for network planning and subnet sizing calculations

- **Network class information (legacy)**: New methods for obtaining classful network information (RFC 791):
  - `getNetworkClass()`: Get the legacy network class ('A', 'B', 'C', 'D', or 'E')
  - `getDefaultClassMask()`: Get the default classful mask (e.g., '255.0.0.0' for Class A)
  - `getDefaultClassPrefix()`: Get the default classful prefix (8, 16, or 24; null for D/E)
  - `isClassful()`: Check if the current subnet uses the classful default mask
  - While classful networking is obsolete (RFC 4632), it is useful for education, certifications, and legacy systems

- **Utilization statistics**: New methods for analyzing subnet efficiency and capacity planning:
  - `getUsableHostPercentage()`: Calculate percentage of addresses that are usable hosts (accounts for network/broadcast overhead)
  - `getUnusableAddressCount()`: Get count of unusable addresses (network + broadcast, or 0 for /31 and /32)
  - `getUtilizationForHosts($requiredHosts)`: Calculate utilization percentage for a given host requirement (values >100% indicate insufficient capacity)
  - `getWastedAddresses($requiredHosts)`: Calculate wasted/unused addresses for a given host requirement (negative values indicate insufficient capacity)
  - Useful for capacity planning, choosing optimal subnet sizes, and minimizing IP address waste

### Documentation
- **Comprehensive documentation reorganization**: Restructured documentation for improved usability:
  - Simplified README with quick start, focused examples, and clear navigation
  - New [docs/](docs/) directory with complete feature guides, API reference, real-world examples, and learning paths
  - Practical real-world examples including IPAM, firewall rules, BGP route optimization, DHCP, DNS, and network automation

## v4.3.0 - 2026-01-11

### New Features
- **SubnetCalculatorFactory**: New factory class for creating SubnetCalculator instances from various input formats:
  - `fromCidr()`: Create from CIDR notation (e.g., "192.168.1.0/24")
  - `fromMask()`: Create from IP address and subnet mask (e.g., "192.168.1.0", "255.255.255.0")
  - `fromRange()`: Create from IP address range (e.g., "192.168.1.0", "192.168.1.255")
  - `fromHostCount()`: Create from IP address and required host count
- **Subnet overlap and conflict detection**: New methods for network planning and conflict prevention:
  - `overlaps()`: Check if two subnets share any IP addresses
  - `contains()`: Check if this subnet fully contains another subnet
  - `isContainedIn()`: Check if this subnet is fully contained within another subnet
  - Useful for firewall rule validation, routing table conflict detection, and network planning

- **IP address range type detection**: New methods for identifying special-purpose IPv4 address ranges (IANA registry compliance):
  - `isPrivate()`: Check if IP is in RFC 1918 private ranges (10.0.0.0/8, 172.16.0.0/12, 192.168.0.0/16)
  - `isPublic()`: Check if IP is publicly routable (not in any special-purpose range)
  - `isLoopback()`: Check if IP is in loopback range (127.0.0.0/8)
  - `isLinkLocal()`: Check if IP is link-local/APIPA (169.254.0.0/16)
  - `isMulticast()`: Check if IP is multicast (224.0.0.0/4)
  - `isCarrierGradeNat()`: Check if IP is in CGN/Shared Address Space (100.64.0.0/10)
  - `isDocumentation()`: Check if IP is reserved for documentation (TEST-NET-1/2/3)
  - `isBenchmarking()`: Check if IP is reserved for benchmarking (198.18.0.0/15)
  - `isReserved()`: Check if IP is reserved for future use (240.0.0.0/4)
  - `isLimitedBroadcast()`: Check if IP is limited broadcast address (255.255.255.255)
  - `isThisNetwork()`: Check if IP is in "this" network range (0.0.0.0/8)
  - `getAddressType()`: Get address type classification as string
  - Useful for security validation, routing decisions, and network classification

- **Wildcard mask calculations**: New methods for wildcard masks (inverse of subnet masks), commonly used in Cisco ACLs and OSPF configurations:
  - `getWildcardMask()`: Returns wildcard mask in dotted quad notation (e.g., "0.0.0.255")
  - `getWildcardMaskQuads()`: Returns wildcard mask as array of quads (e.g., ['0', '0', '0', '255'])
  - `getWildcardMaskHex()`: Returns wildcard mask in hexadecimal format (e.g., "000000FF")
  - `getWildcardMaskBinary()`: Returns wildcard mask in binary format (e.g., "00000000000000000000000011111111")
  - `getWildcardMaskInteger()`: Returns wildcard mask as integer value (e.g., 255)

### Improvements
- **Test organization**: Refactored test suite into smaller, focused test files grouped by functionality for better maintainability and clarity

## v4.2.0 - 2026-01-10

### New Features
- Added project logo

### Fixed
- **RFC 3021 compliance for /31 networks**: Fixed getMinHost(), getMaxHost(), and their variant methods (*Quads, *Hex, *Binary, *Integer) to correctly calculate host ranges for /31 point-to-point networks. Previously these methods returned the input IP for both min and max; they now correctly return the lower IP (network portion) as min host and higher IP (broadcast) as max host. This aligns with getNumberAddressableHosts() which already correctly reported 2 usable hosts for /31 networks.

## v4.1.0 - 2024-02-09

### New Features
- Network splitting capability via `split` method
- CIDR notation retrieval through `getCidrNotation`

### Improvements
- Enhanced compatibility extending through PHP 8.4

## v4.0.0 - 2023-12-29

### New Features
- IPv4 ARPA Domain functionality for reverse DNS lookups
- IP address integer representations:
  - `getIPAddressInteger`
  - `getMinHostInteger`
  - `getMaxHostInteger`
  - `getSubnetMaskInteger`
  - `getNetworkPortionInteger`
  - `getHostPortionInteger`

### Improvements
- ARPA domain and integer values integrated into reports
- PHP minimum version requirement raised to 7.2

## v3.1.0 - 2023-12-19

### New Features
- IP address subnet membership validation

## v3.0.0 - 2023-10-27

### New Features
- Complete IP address enumeration capability
- Host IP address listing
- JsonSerializable interface implementation
- SubnetReport interface for custom reporting options

## v2.1.0 - 2023-04-30

### New Features
- Minimum host calculation
- Maximum host calculation
- Addressable host range specification
