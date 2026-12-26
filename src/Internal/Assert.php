<?php

declare(strict_types=1);

namespace IPv4\Internal;

use IPv4\Subnet;

/**
 * Shared input validation.
 *
 * @internal This class is not part of the public API
 */
final class Assert
{
    /**
     * Longest input quoted whole in an exception message: room for any valid IPv4 address, mask or CIDR, and for
     * diagnosable invalid input such as a CIDR with a 309-digit prefix that overflows to INF
     */
    private const EXCERPT_BYTES = 512;

    /**
     * Assert that all elements are Subnet instances.
     *
     * @param array<mixed> $subnets
     *
     * @throws \InvalidArgumentException If any element is not a Subnet
     */
    public static function allSubnets(array $subnets): void
    {
        foreach ($subnets as $i => $subnet) {
            if (!$subnet instanceof Subnet) {
                throw new \InvalidArgumentException(
                    \sprintf('Expected Subnet at index %s, got %s', self::excerpt((string) $i), \get_debug_type($subnet))
                );
            }
        }
    }

    /**
     * Shorten input for quoting in an exception message.
     *
     * Input up to 512 bytes is returned whole; longer input is cut to at most its first 512 bytes followed by "...",
     * so an oversized argument is not copied into the message, where it could exhaust memory_limit before the
     * exception reaches the caller. The cut backs up to a UTF-8 character boundary, so valid UTF-8 input stays valid.
     *
     * @param string $value
     *
     * @return string
     */
    public static function excerpt(string $value): string
    {
        if (\strlen($value) <= self::EXCERPT_BYTES) {
            return $value;
        }

        // A UTF-8 continuation byte (10xxxxxx) just past the cut means a character straddles it: back up to the
        // character's lead byte, at most three bytes, since no character is longer than four
        $length = self::EXCERPT_BYTES;
        while ($length > self::EXCERPT_BYTES - 3 && (\ord($value[$length]) & 0xC0) === 0x80) {
            $length--;
        }

        return \substr($value, 0, $length) . '...';
    }

    /**
     * Prevent instantiation.
     * @psalm-suppress UnusedConstructor
     * @codeCoverageIgnore
     */
    private function __construct()
    {
    }
}
