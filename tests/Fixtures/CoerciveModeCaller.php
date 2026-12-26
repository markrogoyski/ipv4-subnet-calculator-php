<?php

// Deliberately no declare(strict_types=1): calls made from this file use coercive typing mode, as calls from an
// application file without it do, so tests can check arguments PHP would convert before the call reaches the library

namespace IPv4\Tests\Fixtures;

use IPv4\Subnet;
use IPv4\SubnetMask;
use IPv4\SubnetParser;
use IPv4\WildcardMask;

/**
 * Calls the library in coercive typing mode.
 */
final class CoerciveModeCaller
{
    /**
     * Call SubnetParser::fromMask() in coercive typing mode.
     *
     * @param mixed $ipAddress
     * @param mixed $subnetMask
     *
     * @return Subnet
     */
    public static function fromMask(mixed $ipAddress, mixed $subnetMask): Subnet
    {
        return SubnetParser::fromMask($ipAddress, $subnetMask);
    }

    /**
     * Call SubnetParser::fromWildcardMask() in coercive typing mode.
     *
     * @param mixed $ipAddress
     * @param mixed $wildcardMask
     *
     * @return Subnet
     */
    public static function fromWildcardMask(mixed $ipAddress, mixed $wildcardMask): Subnet
    {
        return SubnetParser::fromWildcardMask($ipAddress, $wildcardMask);
    }

    /**
     * Call SubnetMask::fromString() in coercive typing mode.
     *
     * @param mixed $subnetMask
     *
     * @return SubnetMask
     */
    public static function subnetMaskFromString(mixed $subnetMask): SubnetMask
    {
        return SubnetMask::fromString($subnetMask);
    }

    /**
     * Call WildcardMask::fromString() in coercive typing mode.
     *
     * @param mixed $wildcardMask
     *
     * @return WildcardMask
     */
    public static function wildcardMaskFromString(mixed $wildcardMask): WildcardMask
    {
        return WildcardMask::fromString($wildcardMask);
    }
}
