<?php

declare(strict_types=1);

namespace IPv4\Tests\Internal;

use IPv4\Internal\Assert;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

class AssertTest extends TestCase
{
    /**
     * @param array<mixed> $subnets
     * @param string       $expectedMessage
     */
    #[Test]
    #[DataProvider('dataProviderForAllSubnetsKeys')]
    public function testAllSubnetsQuotesAtMost512BytesOfKey(array $subnets, string $expectedMessage): void
    {
        // Given - An array with an element that is not a Subnet

        // Then
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessageMatches('/\A' . \preg_quote($expectedMessage, '/') . '\z/');

        // When
        Assert::allSubnets($subnets);
    }

    /**
     * @return array<string, array{array<mixed>, string}> [subnets, expectedMessage]
     */
    public static function dataProviderForAllSubnetsKeys(): array
    {
        return [
            'integer key'   => [[7 => 'x'], 'Expected Subnet at index 7, got string'],
            'short key'     => [['lan' => null], 'Expected Subnet at index lan, got null'],
            '512-byte key'  => [[\str_repeat('k', 512) => 5], 'Expected Subnet at index ' . \str_repeat('k', 512) . ', got int'],
            'oversized key' => [[\str_repeat('k', 600) => 5], 'Expected Subnet at index ' . \str_repeat('k', 512) . '..., got int'],
        ];
    }

    /**
     * @param string $value
     * @param string $expected
     */
    #[Test]
    #[DataProvider('dataProviderForExcerpt')]
    public function testExcerpt(string $value, string $expected): void
    {
        // Given - A string to quote in an exception message

        // When
        $excerpt = Assert::excerpt($value);

        // Then - Up to 512 bytes are kept whole; longer strings keep their first 512 bytes, then "..."
        $this->assertSame($expected, $excerpt);
    }

    /**
     * @return array<string, array{string, string}> [value, expected]
     */
    public static function dataProviderForExcerpt(): array
    {
        return [
            'empty'                             => ['', ''],
            'short'                             => ['192.168.1.0/33', '192.168.1.0/33'],
            '511 bytes'                         => [\str_repeat('a', 511), \str_repeat('a', 511)],
            '512 bytes'                         => [\str_repeat('a', 512), \str_repeat('a', 512)],
            '512 bytes ending in 2-byte char'   => [\str_repeat('a', 510) . 'é', \str_repeat('a', 510) . 'é'],
            '513 bytes'                         => [\str_repeat('a', 513), \str_repeat('a', 512) . '...'],
            '1 MiB'                             => [\str_repeat('a', 1024 * 1024), \str_repeat('a', 512) . '...'],
            '2-byte char ends at the cut'       => [\str_repeat('a', 510) . 'éb', \str_repeat('a', 510) . 'é...'],
            '2-byte char straddles the cut'     => [\str_repeat('a', 511) . 'é', \str_repeat('a', 511) . '...'],
            '3-byte char straddles the cut'     => [\str_repeat('a', 510) . '€', \str_repeat('a', 510) . '...'],
            '4-byte char straddles by one byte' => [\str_repeat('a', 509) . '😀', \str_repeat('a', 509) . '...'],
            '4-byte char straddles by three'    => [\str_repeat('a', 511) . '😀', \str_repeat('a', 511) . '...'],
            'invalid UTF-8 backs up at most 3'  => [\str_repeat("\x80", 600), \str_repeat("\x80", 509) . '...'],
        ];
    }
}
