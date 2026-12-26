<?php

declare(strict_types=1);

namespace IPv4\Tests;

use IPv4\AddressType;
use IPv4\IPAddress;
use IPv4\NetworkClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;

class IPAddressTest extends \PHPUnit\Framework\TestCase
{
    #[Test]
    #[DataProvider('dataProviderForValidIpAddresses')]
    public function testConstructorAcceptsValidIpAddress(string $ipAddress): void
    {
        // Given - A valid IP address string

        // When
        $ip = new IPAddress($ipAddress);

        // Then
        $this->assertSame($ipAddress, $ip->asQuads());
    }

    /**
     * @return array<string, array{string}>
     */
    public static function dataProviderForValidIpAddresses(): array
    {
        return [
            'min IP' => ['0.0.0.0'],
            'max IP' => ['255.255.255.255'],
            'typical private' => ['192.168.1.1'],
            'loopback' => ['127.0.0.1'],
            'public IP' => ['8.8.8.8'],
            'class A' => ['10.20.30.40'],
            'class B' => ['172.16.50.100'],
            'class C' => ['192.168.100.50'],
            'multicast' => ['224.0.0.1'],
            'broadcast' => ['255.255.255.255'],
        ];
    }

    #[Test]
    #[DataProvider('dataProviderForInvalidIpAddresses')]
    public function testConstructorThrowsExceptionForInvalidIpAddress(string $invalidIp): void
    {
        // Then
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage("Invalid IPv4 address: '{$invalidIp}'");

        // When
        new IPAddress($invalidIp);
    }

    /**
     * @return array<string, array{string}>
     */
    public static function dataProviderForInvalidIpAddresses(): array
    {
        return [
            'octet too high' => ['256.1.1.1'],
            'negative octet' => ['-1.0.0.0'],
            'too many octets' => ['192.168.1.1.1'],
            'too few octets' => ['192.168.1'],
            'empty string' => [''],
            'non-numeric' => ['abc.def.ghi.jkl'],
            'partial invalid' => ['192.168.256.1'],
            'IPv6 address' => ['2001:db8::1'],
            'missing dots' => ['192168011'],
        ];
    }

    #[Test]
    public function testConstructorQuotesAtMost512BytesOfInvalidInput(): void
    {
        // Given - An invalid address string longer than 512 bytes
        $invalidIp = \str_repeat('1', 600);

        // Then - The message quotes its first 512 bytes, then "..."
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessageMatches('/\A' . \preg_quote("Invalid IPv4 address: '" . \str_repeat('1', 512) . "...'", '/') . '\z/');

        // When
        new IPAddress($invalidIp);
    }

    #[Test]
    #[DataProvider('dataProviderForFromInteger')]
    public function testFromIntegerCreatesCorrectIpAddress(int $integer, string $expectedIp): void
    {
        // Given - An integer representation of an IP address

        // When
        $ip = IPAddress::fromInteger($integer);

        // Then
        $this->assertSame($expectedIp, $ip->asQuads());
    }

    /**
     * @return array<string, array{int, string}>
     */
    public static function dataProviderForFromInteger(): array
    {
        return [
            'zero'                => [0, '0.0.0.0'],
            'max value'           => [4_294_967_295, '255.255.255.255'],
            'localhost'           => [2_130_706_433, '127.0.0.1'],
            'google DNS'          => [134_744_072, '8.8.8.8'],
            'private 192.168.1.1' => [3_232_235_777, '192.168.1.1'],
            'private 10.0.0.1'    => [167_772_161, '10.0.0.1'],
        ];
    }

    #[Test]
    #[DataProvider('dataProviderForOutOfRangeIntegers')]
    public function testFromIntegerThrowsExceptionForOutOfRangeInteger(int $integer): void
    {
        // Given - An integer outside the IPv4 range

        // Then
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage("IP integer out of range: {$integer}");

        // When
        IPAddress::fromInteger($integer);
    }

    /**
     * @return array<string, array{int}>
     */
    public static function dataProviderForOutOfRangeIntegers(): array
    {
        return [
            'negative one'         => [-1],
            'one above max'        => [4_294_967_296],
            'overflow by 2^32 + 5' => [4_294_967_301],
            'PHP_INT_MIN'          => [\PHP_INT_MIN],
            'PHP_INT_MAX'          => [\PHP_INT_MAX],
        ];
    }

    #[Test]
    #[DataProvider('dataProviderForFromInteger')]
    public function testConstructorFromIntegerMatchesConstructorFromString(int $integer, string $dottedQuad): void
    {
        // Given
        $fromString = new IPAddress($dottedQuad);

        // When
        $fromInteger = new IPAddress($integer);

        // Then - Both construction paths produce the same address in every form
        $this->assertSame($dottedQuad, $fromInteger->asQuads());
        $this->assertSame($fromString->asArray(), $fromInteger->asArray());
        $this->assertSame($fromString->asInteger(), $fromInteger->asInteger());
        $this->assertSame($fromString->addressType(), $fromInteger->addressType());
        $this->assertSame($fromString->isLimitedBroadcast(), $fromInteger->isLimitedBroadcast());
        $this->assertTrue($fromInteger->equals($fromString));
        $this->assertTrue($fromString->equals($fromInteger));
    }

    #[Test]
    #[DataProvider('dataProviderForOutOfRangeIntegers')]
    public function testConstructorThrowsExceptionForOutOfRangeInteger(int $integer): void
    {
        // Given - An integer outside the IPv4 range

        // Then
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage("IP integer out of range: {$integer}");

        // When
        new IPAddress($integer);
    }

    #[Test]
    public function testConstructorRejectsNumericStringAsDottedQuad(): void
    {
        // Given - The integer form of 192.168.1.1, passed as a string

        // Then - Strings are always parsed as dotted quads
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage("Invalid IPv4 address: '3232235777'");

        // When
        new IPAddress('3232235777');
    }

    #[Test]
    #[DataProvider('dataProviderForFormatting')]
    public function testAsQuadsReturnsCorrectFormat(string $ipAddress): void
    {
        // Given
        $ip = new IPAddress($ipAddress);

        // When
        $result = $ip->asQuads();

        // Then
        $this->assertSame($ipAddress, $result);
    }

    #[Test]
    #[DataProvider('dataProviderForFormatting')]
    public function testAsArrayReturnsCorrectFormat(string $ipAddress, array $expectedArray): void
    {
        // Given
        $ip = new IPAddress($ipAddress);

        // When
        $result = $ip->asArray();

        // Then
        $this->assertSame($expectedArray, $result);
    }

    #[Test]
    #[DataProvider('dataProviderForFormatting')]
    public function testAsHexReturnsCorrectFormat(string $ipAddress, array $expectedArray, string $expectedHex): void
    {
        // Given
        $ip = new IPAddress($ipAddress);

        // When
        $result = $ip->asHex();

        // Then
        $this->assertSame($expectedHex, $result);
    }

    #[Test]
    #[DataProvider('dataProviderForFormatting')]
    public function testAsBinaryReturnsCorrectFormat(
        string $ipAddress,
        array $expectedArray,
        string $expectedHex,
        string $expectedBinary
    ): void {
        // Given
        $ip = new IPAddress($ipAddress);

        // When
        $result = $ip->asBinary();

        // Then
        $this->assertSame($expectedBinary, $result);
    }

    #[Test]
    #[DataProvider('dataProviderForFormatting')]
    public function testAsIntegerReturnsCorrectFormat(
        string $ipAddress,
        array $expectedArray,
        string $expectedHex,
        string $expectedBinary,
        int $expectedInteger
    ): void {
        // Given
        $ip = new IPAddress($ipAddress);

        // When
        $result = $ip->asInteger();

        // Then
        $this->assertSame($expectedInteger, $result);
    }

    /**
     * @return array<string, array{string, string[], string, string, int}>
     */
    public static function dataProviderForFormatting(): array
    {
        return [
            '0.0.0.0' => [
                '0.0.0.0',
                ['0', '0', '0', '0'],
                '00000000',
                '00000000000000000000000000000000',
                0,
            ],
            '255.255.255.255' => [
                '255.255.255.255',
                ['255', '255', '255', '255'],
                'FFFFFFFF',
                '11111111111111111111111111111111',
                4_294_967_295,
            ],
            '192.168.1.1' => [
                '192.168.1.1',
                ['192', '168', '1', '1'],
                'C0A80101',
                '11000000101010000000000100000001',
                3_232_235_777,
            ],
            '10.20.30.40' => [
                '10.20.30.40',
                ['10', '20', '30', '40'],
                '0A141E28',
                '00001010000101000001111000101000',
                169_090_600,
            ],
            '127.0.0.1' => [
                '127.0.0.1',
                ['127', '0', '0', '1'],
                '7F000001',
                '01111111000000000000000000000001',
                2_130_706_433,
            ],
        ];
    }

    #[Test]
    public function testToStringReturnsQuads(): void
    {
        // Given
        $ip = new IPAddress('192.168.1.100');

        // When
        $result = (string) $ip;

        // Then
        $this->assertSame('192.168.1.100', $result);
    }

    #[Test]
    #[DataProvider('dataProviderForIsPrivate')]
    public function testIsPrivateIdentifiesPrivateAddresses(string $ipAddress, bool $expectedResult): void
    {
        // Given
        $ip = new IPAddress($ipAddress);

        // When
        $result = $ip->isPrivate();

        // Then
        $this->assertSame($expectedResult, $result);
    }

    /**
     * @return array<string, array{string, bool}>
     */
    public static function dataProviderForIsPrivate(): array
    {
        return [
            // RFC 1918 Private ranges
            '10.0.0.0 start' => ['10.0.0.0', true],
            '10.128.50.100' => ['10.128.50.100', true],
            '10.255.255.255 end' => ['10.255.255.255', true],
            '172.16.0.0 start' => ['172.16.0.0', true],
            '172.20.10.5' => ['172.20.10.5', true],
            '172.31.255.255 end' => ['172.31.255.255', true],
            '192.168.0.0 start' => ['192.168.0.0', true],
            '192.168.1.1' => ['192.168.1.1', true],
            '192.168.255.255 end' => ['192.168.255.255', true],
            // Edge cases - just outside private ranges
            '9.255.255.255' => ['9.255.255.255', false],
            '11.0.0.0' => ['11.0.0.0', false],
            '172.15.255.255' => ['172.15.255.255', false],
            '172.32.0.0' => ['172.32.0.0', false],
            '192.167.255.255' => ['192.167.255.255', false],
            '192.169.0.0' => ['192.169.0.0', false],
            // Public addresses
            '8.8.8.8' => ['8.8.8.8', false],
            '1.1.1.1' => ['1.1.1.1', false],
            '208.67.222.222' => ['208.67.222.222', false],
        ];
    }

    #[Test]
    #[DataProvider('dataProviderForIsPublic')]
    public function testIsPublicIdentifiesPublicAddresses(string $ipAddress, bool $expectedResult): void
    {
        // Given
        $ip = new IPAddress($ipAddress);

        // When
        $result = $ip->isPublic();

        // Then
        $this->assertSame($expectedResult, $result);
    }

    /**
     * @return array<string, array{string, bool}>
     */
    public static function dataProviderForIsPublic(): array
    {
        return [
            'google DNS' => ['8.8.8.8', true],
            'cloudflare DNS' => ['1.1.1.1', true],
            'public IP' => ['208.67.222.222', true],
            'private 10.x' => ['10.0.0.1', false],
            'private 172.16.x' => ['172.16.0.1', false],
            'private 192.168.x' => ['192.168.1.1', false],
            'loopback' => ['127.0.0.1', false],
            'link-local' => ['169.254.1.1', false],
            'multicast' => ['224.0.0.1', false],
            'carrier-grade NAT' => ['100.64.0.1', false],
            'documentation' => ['192.0.2.1', false],
            'benchmarking' => ['198.18.0.1', false],
            'reserved' => ['240.0.0.1', false],
            'this network' => ['0.0.0.1', false],
            'IETF protocol' => ['192.0.0.1', false],
            '6to4 relay' => ['192.88.99.1', false],
            'IANA reserved AS112-v4' => ['192.31.196.1', false],
            'IANA reserved AMT' => ['192.52.193.1', false],
            'IANA reserved Direct Delegation AS112' => ['192.175.48.1', false],
        ];
    }

    #[Test]
    #[DataProvider('dataProviderForIsLoopback')]
    public function testIsLoopbackIdentifiesLoopbackAddresses(string $ipAddress, bool $expectedResult): void
    {
        // Given
        $ip = new IPAddress($ipAddress);

        // When
        $result = $ip->isLoopback();

        // Then
        $this->assertSame($expectedResult, $result);
    }

    /**
     * @return array<string, array{string, bool}>
     */
    public static function dataProviderForIsLoopback(): array
    {
        return [
            '127.0.0.0 start' => ['127.0.0.0', true],
            'localhost' => ['127.0.0.1', true],
            '127.128.0.1' => ['127.128.0.1', true],
            '127.255.255.255 end' => ['127.255.255.255', true],
            '126.255.255.255' => ['126.255.255.255', false],
            '128.0.0.0' => ['128.0.0.0', false],
            'public IP' => ['8.8.8.8', false],
        ];
    }

    #[Test]
    #[DataProvider('dataProviderForIsLinkLocal')]
    public function testIsLinkLocalIdentifiesLinkLocalAddresses(string $ipAddress, bool $expectedResult): void
    {
        // Given
        $ip = new IPAddress($ipAddress);

        // When
        $result = $ip->isLinkLocal();

        // Then
        $this->assertSame($expectedResult, $result);
    }

    /**
     * @return array<string, array{string, bool}>
     */
    public static function dataProviderForIsLinkLocal(): array
    {
        return [
            '169.254.0.0 start' => ['169.254.0.0', true],
            '169.254.1.1 APIPA' => ['169.254.1.1', true],
            '169.254.255.255 end' => ['169.254.255.255', true],
            '169.253.255.255' => ['169.253.255.255', false],
            '169.255.0.0' => ['169.255.0.0', false],
            'public IP' => ['8.8.8.8', false],
        ];
    }

    #[Test]
    #[DataProvider('dataProviderForIsMulticast')]
    public function testIsMulticastIdentifiesMulticastAddresses(string $ipAddress, bool $expectedResult): void
    {
        // Given
        $ip = new IPAddress($ipAddress);

        // When
        $result = $ip->isMulticast();

        // Then
        $this->assertSame($expectedResult, $result);
    }

    /**
     * @return array<string, array{string, bool}>
     */
    public static function dataProviderForIsMulticast(): array
    {
        return [
            '224.0.0.0 start' => ['224.0.0.0', true],
            '224.0.0.1 all hosts' => ['224.0.0.1', true],
            '239.255.255.255 end' => ['239.255.255.255', true],
            '230.1.2.3' => ['230.1.2.3', true],
            '223.255.255.255' => ['223.255.255.255', false],
            '240.0.0.0' => ['240.0.0.0', false],
            'public IP' => ['8.8.8.8', false],
        ];
    }

    #[Test]
    #[DataProvider('dataProviderForIsCarrierGradeNat')]
    public function testIsCarrierGradeNatIdentifiesCgnatAddresses(string $ipAddress, bool $expectedResult): void
    {
        // Given
        $ip = new IPAddress($ipAddress);

        // When
        $result = $ip->isCarrierGradeNat();

        // Then
        $this->assertSame($expectedResult, $result);
    }

    /**
     * @return array<string, array{string, bool}>
     */
    public static function dataProviderForIsCarrierGradeNat(): array
    {
        return [
            '100.64.0.0 start' => ['100.64.0.0', true],
            '100.64.1.1' => ['100.64.1.1', true],
            '100.127.255.255 end' => ['100.127.255.255', true],
            '100.100.100.100' => ['100.100.100.100', true],
            '100.63.255.255' => ['100.63.255.255', false],
            '100.128.0.0' => ['100.128.0.0', false],
            'public IP' => ['8.8.8.8', false],
        ];
    }

    #[Test]
    #[DataProvider('dataProviderForIsDocumentation')]
    public function testIsDocumentationIdentifiesDocumentationAddresses(string $ipAddress, bool $expectedResult): void
    {
        // Given
        $ip = new IPAddress($ipAddress);

        // When
        $result = $ip->isDocumentation();

        // Then
        $this->assertSame($expectedResult, $result);
    }

    /**
     * @return array<string, array{string, bool}>
     */
    public static function dataProviderForIsDocumentation(): array
    {
        return [
            // TEST-NET-1: 192.0.2.0/24
            '192.0.2.0 start TEST-NET-1' => ['192.0.2.0', true],
            '192.0.2.100' => ['192.0.2.100', true],
            '192.0.2.255 end TEST-NET-1' => ['192.0.2.255', true],
            // TEST-NET-2: 198.51.100.0/24
            '198.51.100.0 start TEST-NET-2' => ['198.51.100.0', true],
            '198.51.100.50' => ['198.51.100.50', true],
            '198.51.100.255 end TEST-NET-2' => ['198.51.100.255', true],
            // TEST-NET-3: 203.0.113.0/24
            '203.0.113.0 start TEST-NET-3' => ['203.0.113.0', true],
            '203.0.113.200' => ['203.0.113.200', true],
            '203.0.113.255 end TEST-NET-3' => ['203.0.113.255', true],
            // Outside ranges
            '192.0.1.255' => ['192.0.1.255', false],
            '192.0.3.0' => ['192.0.3.0', false],
            '198.51.99.255' => ['198.51.99.255', false],
            '198.51.101.0' => ['198.51.101.0', false],
            '203.0.112.255' => ['203.0.112.255', false],
            '203.0.114.0' => ['203.0.114.0', false],
            'public IP' => ['8.8.8.8', false],
        ];
    }

    #[Test]
    #[DataProvider('dataProviderForIsBenchmarking')]
    public function testIsBenchmarkingIdentifiesBenchmarkingAddresses(string $ipAddress, bool $expectedResult): void
    {
        // Given
        $ip = new IPAddress($ipAddress);

        // When
        $result = $ip->isBenchmarking();

        // Then
        $this->assertSame($expectedResult, $result);
    }

    /**
     * @return array<string, array{string, bool}>
     */
    public static function dataProviderForIsBenchmarking(): array
    {
        return [
            '198.18.0.0 start' => ['198.18.0.0', true],
            '198.18.100.100' => ['198.18.100.100', true],
            '198.19.255.255 end' => ['198.19.255.255', true],
            '198.19.128.50' => ['198.19.128.50', true],
            '198.17.255.255' => ['198.17.255.255', false],
            '198.20.0.0' => ['198.20.0.0', false],
            'public IP' => ['8.8.8.8', false],
        ];
    }

    #[Test]
    #[DataProvider('dataProviderForIsReserved')]
    public function testIsReservedIdentifiesReservedAddresses(string $ipAddress, bool $expectedResult): void
    {
        // Given
        $ip = new IPAddress($ipAddress);

        // When
        $result = $ip->isReserved();

        // Then
        $this->assertSame($expectedResult, $result);
    }

    /**
     * @return array<string, array{string, bool}>
     */
    public static function dataProviderForIsReserved(): array
    {
        return [
            '240.0.0.0 start' => ['240.0.0.0', true],
            '250.100.50.25' => ['250.100.50.25', true],
            '255.255.255.254' => ['255.255.255.254', true],
            '255.255.255.255 broadcast' => ['255.255.255.255', true],
            '239.255.255.255' => ['239.255.255.255', false],
            'public IP' => ['8.8.8.8', false],
        ];
    }

    #[Test]
    #[DataProvider('dataProviderForIsLimitedBroadcast')]
    public function testIsLimitedBroadcastIdentifiesBroadcastAddress(string $ipAddress, bool $expectedResult): void
    {
        // Given
        $ip = new IPAddress($ipAddress);

        // When
        $result = $ip->isLimitedBroadcast();

        // Then
        $this->assertSame($expectedResult, $result);
    }

    /**
     * @return array<string, array{string, bool}>
     */
    public static function dataProviderForIsLimitedBroadcast(): array
    {
        return [
            'broadcast address' => ['255.255.255.255', true],
            'almost broadcast' => ['255.255.255.254', false],
            'zero' => ['0.0.0.0', false],
            'typical IP' => ['192.168.1.1', false],
        ];
    }

    #[Test]
    #[DataProvider('dataProviderForIsThisNetwork')]
    public function testIsThisNetworkIdentifiesThisNetworkAddresses(string $ipAddress, bool $expectedResult): void
    {
        // Given
        $ip = new IPAddress($ipAddress);

        // When
        $result = $ip->isThisNetwork();

        // Then
        $this->assertSame($expectedResult, $result);
    }

    /**
     * @return array<string, array{string, bool}>
     */
    public static function dataProviderForIsThisNetwork(): array
    {
        return [
            '0.0.0.0 start' => ['0.0.0.0', true],
            '0.0.0.1' => ['0.0.0.1', true],
            '0.128.50.100' => ['0.128.50.100', true],
            '0.255.255.255 end' => ['0.255.255.255', true],
            '1.0.0.0' => ['1.0.0.0', false],
            'typical IP' => ['192.168.1.1', false],
        ];
    }

    #[Test]
    #[DataProvider('dataProviderForIsIetfProtocol')]
    public function testIsIetfProtocolIdentifiesIetfProtocolAddresses(string $ipAddress, bool $expectedResult): void
    {
        // Given
        $ip = new IPAddress($ipAddress);

        // When
        $result = $ip->isIetfProtocol();

        // Then
        $this->assertSame($expectedResult, $result);
    }

    /**
     * @return array<string, array{string, bool}>
     */
    public static function dataProviderForIsIetfProtocol(): array
    {
        return [
            '192.0.0.0 start' => ['192.0.0.0', true],
            '192.0.0.1 DS-Lite' => ['192.0.0.1', true],
            '192.0.0.100' => ['192.0.0.100', true],
            '192.0.0.255 end' => ['192.0.0.255', true],
            '191.255.255.255' => ['191.255.255.255', false],
            '192.0.1.0' => ['192.0.1.0', false],
            '192.0.2.0 TEST-NET-1' => ['192.0.2.0', false],
            'public IP' => ['8.8.8.8', false],
        ];
    }

    #[Test]
    #[DataProvider('dataProviderForIs6to4Relay')]
    public function testIs6to4RelayIdentifies6to4RelayAddresses(string $ipAddress, bool $expectedResult): void
    {
        // Given
        $ip = new IPAddress($ipAddress);

        // When
        $result = $ip->is6to4Relay();

        // Then
        $this->assertSame($expectedResult, $result);
    }

    /**
     * @return array<string, array{string, bool}>
     */
    public static function dataProviderForIs6to4Relay(): array
    {
        return [
            '192.88.99.0 start' => ['192.88.99.0', true],
            '192.88.99.1 anycast' => ['192.88.99.1', true],
            '192.88.99.2 6a44 relay excluded' => ['192.88.99.2', false],
            '192.88.99.3' => ['192.88.99.3', true],
            '192.88.99.100' => ['192.88.99.100', true],
            '192.88.99.255 end' => ['192.88.99.255', true],
            '192.88.98.255' => ['192.88.98.255', false],
            '192.88.100.0' => ['192.88.100.0', false],
            'public IP' => ['8.8.8.8', false],
        ];
    }

    #[Test]
    #[DataProvider('dataProviderForIsIanaReserved')]
    public function testIsIanaReservedIdentifiesIanaReservedAddresses(string $ipAddress, bool $expectedResult): void
    {
        // Given
        $ip = new IPAddress($ipAddress);

        // When
        $result = $ip->isIanaReserved();

        // Then
        $this->assertSame($expectedResult, $result);
    }

    /**
     * @return array<string, array{string, bool}>
     */
    public static function dataProviderForIsIanaReserved(): array
    {
        return [
            // AS112-v4: 192.31.196.0/24 (RFC 7535)
            '192.31.196.0 start AS112-v4' => ['192.31.196.0', true],
            '192.31.196.1' => ['192.31.196.1', true],
            '192.31.196.255 end AS112-v4' => ['192.31.196.255', true],
            // AMT: 192.52.193.0/24 (RFC 7450)
            '192.52.193.0 start AMT' => ['192.52.193.0', true],
            '192.52.193.100' => ['192.52.193.100', true],
            '192.52.193.255 end AMT' => ['192.52.193.255', true],
            // Direct Delegation AS112: 192.175.48.0/24 (RFC 7534)
            '192.175.48.0 start Direct Delegation' => ['192.175.48.0', true],
            '192.175.48.50' => ['192.175.48.50', true],
            '192.175.48.255 end Direct Delegation' => ['192.175.48.255', true],
            // 6a44 relay anycast: 192.88.99.2/32 (RFC 6751)
            '192.88.99.2 6a44 relay' => ['192.88.99.2', true],
            '192.88.99.1 6to4 relay' => ['192.88.99.1', false],
            '192.88.99.3 6to4 relay' => ['192.88.99.3', false],
            // Outside ranges
            '192.31.195.255' => ['192.31.195.255', false],
            '192.31.197.0' => ['192.31.197.0', false],
            '192.52.192.255' => ['192.52.192.255', false],
            '192.52.194.0' => ['192.52.194.0', false],
            '192.175.47.255' => ['192.175.47.255', false],
            '192.175.49.0' => ['192.175.49.0', false],
            'public IP' => ['8.8.8.8', false],
        ];
    }

    #[Test]
    #[DataProvider('dataProviderForAddressType')]
    public function testAddressTypeReturnsCorrectClassification(string $ipAddress, AddressType $expectedType): void
    {
        // Given
        $ip = new IPAddress($ipAddress);

        // When
        $result = $ip->addressType();

        // Then
        $this->assertSame($expectedType, $result);
    }

    /**
     * @return array<string, array{string, AddressType}>
     */
    public static function dataProviderForAddressType(): array
    {
        return [
            'this network' => ['0.0.0.1', AddressType::ThisNetwork],
            'private 10.x' => ['10.0.0.1', AddressType::Private],
            'private 172.16.x' => ['172.16.0.1', AddressType::Private],
            'private 192.168.x' => ['192.168.1.1', AddressType::Private],
            'loopback' => ['127.0.0.1', AddressType::Loopback],
            'link-local' => ['169.254.1.1', AddressType::LinkLocal],
            'carrier-grade NAT' => ['100.64.1.1', AddressType::CarrierGradeNat],
            'documentation' => ['192.0.2.1', AddressType::Documentation],
            'benchmarking' => ['198.18.0.1', AddressType::Benchmarking],
            'multicast' => ['224.0.0.1', AddressType::Multicast],
            'limited broadcast' => ['255.255.255.255', AddressType::LimitedBroadcast],
            'IETF protocol' => ['192.0.0.1', AddressType::IetfProtocol],
            'deprecated 6to4' => ['192.88.99.1', AddressType::Deprecated6to4],
            'deprecated 6to4 after 6a44 relay' => ['192.88.99.3', AddressType::Deprecated6to4],
            'IANA reserved 6a44 relay' => ['192.88.99.2', AddressType::IanaReserved],
            'reserved' => ['240.0.0.1', AddressType::Reserved],
            'IANA reserved AS112-v4' => ['192.31.196.1', AddressType::IanaReserved],
            'IANA reserved AMT' => ['192.52.193.1', AddressType::IanaReserved],
            'IANA reserved Direct Delegation' => ['192.175.48.1', AddressType::IanaReserved],
            'public' => ['8.8.8.8', AddressType::Public],
        ];
    }

    #[Test]
    #[DataProvider('dataProviderForIsPublicAgreesWithAddressType')]
    public function testIsPublicAgreesWithAddressType(string $ipAddress): void
    {
        // Given
        $ip = new IPAddress($ipAddress);

        // When
        $isPublic = $ip->isPublic();
        $addressType = $ip->addressType();

        // Then
        $this->assertSame($addressType === AddressType::Public, $isPublic);
    }

    /**
     * Range boundaries and their just-outside neighbors for every special-purpose range.
     *
     * @return array<string, array{string}>
     */
    public static function dataProviderForIsPublicAgreesWithAddressType(): array
    {
        return [
            'this network first'            => ['0.0.0.0'],
            'this network last'             => ['0.255.255.255'],
            'after this network'            => ['1.0.0.0'],
            'before 10/8'                   => ['9.255.255.255'],
            'private 10/8 first'            => ['10.0.0.0'],
            'private 10/8 last'             => ['10.255.255.255'],
            'after 10/8'                    => ['11.0.0.0'],
            'before CGNAT'                  => ['100.63.255.255'],
            'CGNAT first'                   => ['100.64.0.0'],
            'CGNAT last'                    => ['100.127.255.255'],
            'after CGNAT'                   => ['100.128.0.0'],
            'before loopback'               => ['126.255.255.255'],
            'loopback first'                => ['127.0.0.0'],
            'loopback last'                 => ['127.255.255.255'],
            'after loopback'                => ['128.0.0.0'],
            'before link-local'             => ['169.253.255.255'],
            'link-local first'              => ['169.254.0.0'],
            'link-local last'               => ['169.254.255.255'],
            'after link-local'              => ['169.255.0.0'],
            'before 172.16/12'              => ['172.15.255.255'],
            'private 172.16/12 first'       => ['172.16.0.0'],
            'private 172.16/12 last'        => ['172.31.255.255'],
            'after 172.16/12'               => ['172.32.0.0'],
            'before IETF protocol'          => ['191.255.255.255'],
            'IETF protocol first'           => ['192.0.0.0'],
            'IETF protocol 192.0.0.9'       => ['192.0.0.9'],
            'IETF protocol last'            => ['192.0.0.255'],
            'TEST-NET-1 first'              => ['192.0.2.0'],
            'TEST-NET-1 last'               => ['192.0.2.255'],
            'after TEST-NET-1'              => ['192.0.3.0'],
            'before AS112-v4'               => ['192.31.195.255'],
            'AS112-v4 first'                => ['192.31.196.0'],
            'AS112-v4 last'                 => ['192.31.196.255'],
            'after AS112-v4'                => ['192.31.197.0'],
            'AMT first'                     => ['192.52.193.0'],
            'AMT last'                      => ['192.52.193.255'],
            'after AMT'                     => ['192.52.194.0'],
            'before 6to4 relay'             => ['192.88.98.255'],
            '6to4 relay first'              => ['192.88.99.0'],
            '6a44 relay anycast'            => ['192.88.99.2'],
            '6to4 relay last'               => ['192.88.99.255'],
            'after 6to4 relay'              => ['192.88.100.0'],
            'before 192.168/16'             => ['192.167.255.255'],
            'private 192.168/16 first'      => ['192.168.0.0'],
            'private 192.168/16 last'       => ['192.168.255.255'],
            'after 192.168/16'              => ['192.169.0.0'],
            'Direct Delegation AS112 first' => ['192.175.48.0'],
            'Direct Delegation AS112 last'  => ['192.175.48.255'],
            'after Direct Delegation AS112' => ['192.175.49.0'],
            'before benchmarking'           => ['198.17.255.255'],
            'benchmarking first'            => ['198.18.0.0'],
            'benchmarking last'             => ['198.19.255.255'],
            'after benchmarking'            => ['198.20.0.0'],
            'TEST-NET-2 first'              => ['198.51.100.0'],
            'TEST-NET-2 last'               => ['198.51.100.255'],
            'after TEST-NET-2'              => ['198.51.101.0'],
            'TEST-NET-3 first'              => ['203.0.113.0'],
            'TEST-NET-3 last'               => ['203.0.113.255'],
            'after TEST-NET-3'              => ['203.0.114.0'],
            'before multicast'              => ['223.255.255.255'],
            'multicast first'               => ['224.0.0.0'],
            'multicast last'                => ['239.255.255.255'],
            'reserved first'                => ['240.0.0.0'],
            'reserved second to last'       => ['255.255.255.254'],
            'limited broadcast'             => ['255.255.255.255'],
            'public 8.8.8.8'                => ['8.8.8.8'],
            'public 1.1.1.1'                => ['1.1.1.1'],
        ];
    }

    #[Test]
    #[DataProvider('dataProviderForIsGloballyReachable')]
    public function testIsGloballyReachableFollowsMostSpecificRegistryEntry(string $ipAddress, bool $expectedResult): void
    {
        // Given
        $ip = new IPAddress($ipAddress);

        // When
        $result = $ip->isGloballyReachable();

        // Then
        $this->assertSame($expectedResult, $result);
    }

    /**
     * IANA IPv4 Special-Purpose Address Registry snapshot of 2026-12-08.
     *
     * @return array<string, array{string, bool}>
     */
    public static function dataProviderForIsGloballyReachable(): array
    {
        return [
            // Ordinary unicast outside the registry
            'ordinary 1.0.0.0'                      => ['1.0.0.0', true],
            'ordinary 8.8.8.8'                      => ['8.8.8.8', true],
            'ordinary 223.255.255.255'              => ['223.255.255.255', true],
            // 0.0.0.0/8 and 0.0.0.0/32
            'this host'                             => ['0.0.0.0', false],
            'this network last'                     => ['0.255.255.255', false],
            // Private-Use and Shared Address Space
            'before 10/8'                           => ['9.255.255.255', true],
            'private 10/8 first'                    => ['10.0.0.0', false],
            'private 10/8 last'                     => ['10.255.255.255', false],
            'after 10/8'                            => ['11.0.0.0', true],
            'before shared'                         => ['100.63.255.255', true],
            'shared first'                          => ['100.64.0.0', false],
            'shared last'                           => ['100.127.255.255', false],
            'after shared'                          => ['100.128.0.0', true],
            'private 172.16/12 first'               => ['172.16.0.0', false],
            'private 172.16/12 last'                => ['172.31.255.255', false],
            'after 172.16/12'                       => ['172.32.0.0', true],
            'private 192.168/16'                    => ['192.168.1.1', false],
            'private 192.168/16 upper half'         => ['192.168.128.0', false],
            'private 192.168/16 last'               => ['192.168.255.255', false],
            // Loopback and link local
            'loopback first'                        => ['127.0.0.0', false],
            'loopback 127.0.0.1'                    => ['127.0.0.1', false],
            'loopback upper half'                   => ['127.128.0.0', false],
            'loopback last'                         => ['127.255.255.255', false],
            'after loopback'                        => ['128.0.0.0', true],
            'link local first'                      => ['169.254.0.0', false],
            'link local last'                       => ['169.254.255.255', false],
            // 192.0.0.0/24 and its more specific entries
            'before IETF protocol'                  => ['191.255.255.255', true],
            'IETF protocol first'                   => ['192.0.0.0', false],
            'service continuity last'               => ['192.0.0.7', false],
            'dummy address 192.0.0.8'               => ['192.0.0.8', false],
            'PCP anycast 192.0.0.9'                 => ['192.0.0.9', true],
            'TURN anycast 192.0.0.10'               => ['192.0.0.10', true],
            'IETF protocol 192.0.0.11'              => ['192.0.0.11', false],
            'IETF protocol 192.0.0.169'             => ['192.0.0.169', false],
            'NAT64/DNS64 discovery 192.0.0.170'     => ['192.0.0.170', false],
            'NAT64/DNS64 discovery 192.0.0.171'     => ['192.0.0.171', false],
            'IETF protocol 192.0.0.172'             => ['192.0.0.172', false],
            'IETF protocol last'                    => ['192.0.0.255', false],
            'after IETF protocol'                   => ['192.0.1.0', true],
            // Documentation and benchmarking
            'TEST-NET-1'                            => ['192.0.2.1', false],
            'TEST-NET-1 last'                       => ['192.0.2.255', false],
            'TEST-NET-2'                            => ['198.51.100.1', false],
            'TEST-NET-2 last'                       => ['198.51.100.255', false],
            'TEST-NET-3 last'                       => ['203.0.113.255', false],
            'after TEST-NET-3'                      => ['203.0.114.0', true],
            'benchmarking first'                    => ['198.18.0.0', false],
            'benchmarking last'                     => ['198.19.255.255', false],
            'after benchmarking'                    => ['198.20.0.0', true],
            // AS112 and AMT
            'before AS112-v4'                       => ['192.31.195.255', true],
            'AS112-v4 first'                        => ['192.31.196.0', true],
            'AS112-v4 last'                         => ['192.31.196.255', true],
            'after AS112-v4'                        => ['192.31.197.0', true],
            'AMT first'                             => ['192.52.193.0', true],
            'AMT last'                              => ['192.52.193.255', true],
            'Direct Delegation AS112 first'         => ['192.175.48.0', true],
            'Direct Delegation AS112 last'          => ['192.175.48.255', true],
            // Deprecated 6to4 relay parent (unspecified) and 6a44 child (explicit false)
            'before 6to4 relay'                     => ['192.88.98.255', true],
            'unspecified 6to4 relay first'          => ['192.88.99.0', false],
            'unspecified 6to4 relay 192.88.99.1'    => ['192.88.99.1', false],
            '6a44 relay anycast'                    => ['192.88.99.2', false],
            'unspecified 6to4 relay 192.88.99.3'    => ['192.88.99.3', false],
            'unspecified 6to4 relay last'           => ['192.88.99.255', false],
            'after 6to4 relay'                      => ['192.88.100.0', true],
            // Multicast is outside this unicast predicate
            'multicast first'                       => ['224.0.0.0', false],
            'multicast globally scoped 233.252.0.1' => ['233.252.0.1', false],
            'multicast last'                        => ['239.255.255.255', false],
            // Reserved and limited broadcast
            'reserved first'                        => ['240.0.0.0', false],
            'reserved second to last'               => ['255.255.255.254', false],
            'limited broadcast'                     => ['255.255.255.255', false],
        ];
    }

    #[Test]
    #[DataProvider('dataProviderForGloballyReachableSpecialPurposeAddresses')]
    public function testGloballyReachableSpecialPurposeAddressesAreStillNotPublic(
        string $ipAddress,
        AddressType $expectedType
    ): void {
        // Given
        $ip = new IPAddress($ipAddress);

        // When
        $isGloballyReachable = $ip->isGloballyReachable();
        $isPublic = $ip->isPublic();
        $addressType = $ip->addressType();

        // Then
        $this->assertTrue($isGloballyReachable);
        $this->assertFalse($isPublic);
        $this->assertSame($expectedType, $addressType);
    }

    /**
     * @return array<string, array{string, AddressType}>
     */
    public static function dataProviderForGloballyReachableSpecialPurposeAddresses(): array
    {
        return [
            'PCP anycast'             => ['192.0.0.9', AddressType::IetfProtocol],
            'TURN anycast'            => ['192.0.0.10', AddressType::IetfProtocol],
            'AS112-v4'                => ['192.31.196.1', AddressType::IanaReserved],
            'AMT'                     => ['192.52.193.1', AddressType::IanaReserved],
            'Direct Delegation AS112' => ['192.175.48.1', AddressType::IanaReserved],
        ];
    }

    #[Test]
    #[DataProvider('dataProviderForIsPublicAgreesWithAddressType')]
    public function testPublicAddressesAreGloballyReachable(string $ipAddress): void
    {
        // Given
        $ip = new IPAddress($ipAddress);

        // When
        $isPublic = $ip->isPublic();
        $isGloballyReachable = $ip->isGloballyReachable();

        // Then
        $this->assertTrue(!$isPublic || $isGloballyReachable, "{$ipAddress} is public but not globally reachable");
    }

    #[Test]
    #[DataProvider('dataProviderForNetworkClass')]
    public function testNetworkClassReturnsCorrectClass(string $ipAddress, NetworkClass $expectedClass): void
    {
        // Given
        $ip = new IPAddress($ipAddress);

        // When
        $result = $ip->networkClass();

        // Then
        $this->assertSame($expectedClass, $result);
    }

    /**
     * @return array<string, array{string, NetworkClass}>
     */
    public static function dataProviderForNetworkClass(): array
    {
        return [
            'Class A min' => ['0.0.0.0', NetworkClass::A],
            'Class A mid' => ['10.0.0.1', NetworkClass::A],
            'Class A max' => ['127.255.255.255', NetworkClass::A],
            'Class B min' => ['128.0.0.0', NetworkClass::B],
            'Class B mid' => ['172.16.0.1', NetworkClass::B],
            'Class B max' => ['191.255.255.255', NetworkClass::B],
            'Class C min' => ['192.0.0.0', NetworkClass::C],
            'Class C mid' => ['192.168.1.1', NetworkClass::C],
            'Class C max' => ['223.255.255.255', NetworkClass::C],
            'Class D min' => ['224.0.0.0', NetworkClass::D],
            'Class D mid' => ['230.1.2.3', NetworkClass::D],
            'Class D max' => ['239.255.255.255', NetworkClass::D],
            'Class E min' => ['240.0.0.0', NetworkClass::E],
            'Class E mid' => ['250.1.2.3', NetworkClass::E],
            'Class E max' => ['255.255.255.255', NetworkClass::E],
        ];
    }

    #[Test]
    #[DataProvider('dataProviderForArpaDomain')]
    public function testArpaDomainReturnsCorrectReverseDns(string $ipAddress, string $expectedArpa): void
    {
        // Given
        $ip = new IPAddress($ipAddress);

        // When
        $result = $ip->arpaDomain();

        // Then
        $this->assertSame($expectedArpa, $result);
    }

    /**
     * @return array<string, array{string, string}>
     */
    public static function dataProviderForArpaDomain(): array
    {
        return [
            'localhost' => ['127.0.0.1', '1.0.0.127.in-addr.arpa'],
            'google DNS' => ['8.8.8.8', '8.8.8.8.in-addr.arpa'],
            'private IP' => ['192.168.1.100', '100.1.168.192.in-addr.arpa'],
            'zero' => ['0.0.0.0', '0.0.0.0.in-addr.arpa'],
            'max' => ['255.255.255.255', '255.255.255.255.in-addr.arpa'],
        ];
    }

    #[Test]
    public function testEqualsReturnsTrueForSameIpAddress(): void
    {
        // Given
        $ip1 = new IPAddress('192.168.1.1');
        $ip2 = new IPAddress('192.168.1.1');

        // When
        $result = $ip1->equals($ip2);

        // Then
        $this->assertTrue($result);
    }

    #[Test]
    public function testEqualsReturnsFalseForDifferentIpAddresses(): void
    {
        // Given
        $ip1 = new IPAddress('192.168.1.1');
        $ip2 = new IPAddress('192.168.1.2');

        // When
        $result = $ip1->equals($ip2);

        // Then
        $this->assertFalse($result);
    }

    #[Test]
    #[DataProvider('dataProviderForEquals')]
    public function testEqualsComparesCorrectly(string $ip1Address, string $ip2Address, bool $expectedResult): void
    {
        // Given
        $ip1 = new IPAddress($ip1Address);
        $ip2 = new IPAddress($ip2Address);

        // When
        $result = $ip1->equals($ip2);

        // Then
        $this->assertSame($expectedResult, $result);
    }

    /**
     * @return array<string, array{string, string, bool}>
     */
    public static function dataProviderForEquals(): array
    {
        return [
            'same IP' => ['192.168.1.1', '192.168.1.1', true],
            'different last octet' => ['192.168.1.1', '192.168.1.2', false],
            'completely different' => ['10.0.0.1', '172.16.0.1', false],
            'zero and max' => ['0.0.0.0', '255.255.255.255', false],
            'both zero' => ['0.0.0.0', '0.0.0.0', true],
            'both max' => ['255.255.255.255', '255.255.255.255', true],
        ];
    }

    #[Test]
    #[DataProvider('dataProviderForJsonEncode')]
    public function testJsonEncodeProducesDottedQuads(string $ipAddress, string $expectedJson): void
    {
        // Given
        $ip = new IPAddress($ipAddress);

        // When
        $result = \json_encode($ip, \JSON_THROW_ON_ERROR);

        // Then
        $this->assertSame($expectedJson, $result);
    }

    /**
     * @return array<string, array{string, string}>
     */
    public static function dataProviderForJsonEncode(): array
    {
        return [
            'zero' => ['0.0.0.0', '"0.0.0.0"'],
            'private' => ['192.168.1.100', '"192.168.1.100"'],
            'max' => ['255.255.255.255', '"255.255.255.255"'],
        ];
    }

    #[Test]
    #[DataProvider('dataProviderForCompare')]
    public function testCompareOrdersByUnsignedIntegerValue(string $left, string $right, int $expected): void
    {
        // Given
        $leftIp = new IPAddress($left);
        $rightIp = new IPAddress($right);

        // When
        $result = $leftIp->compare($rightIp);

        // Then
        $this->assertSame($expected, $result);
    }

    /**
     * @return array<string, array{string, string, int}>
     */
    public static function dataProviderForCompare(): array
    {
        return [
            'lower first octet before higher' => ['9.255.255.255', '10.0.0.0', -1],
            'higher first octet after lower'  => ['10.0.0.0', '9.255.255.255', 1],
            'private A before private C'      => ['10.0.0.0', '192.168.0.1', -1],
            'private C before max'            => ['192.168.0.1', '255.255.255.255', -1],
            'high bit clear before high bit'  => ['127.255.255.255', '128.0.0.0', -1],
            'max after zero'                  => ['255.255.255.255', '0.0.0.0', 1],
            'equal private addresses'         => ['192.168.0.1', '192.168.0.1', 0],
            'equal zero addresses'            => ['0.0.0.0', '0.0.0.0', 0],
            'equal max addresses'             => ['255.255.255.255', '255.255.255.255', 0],
        ];
    }

    #[Test]
    public function testCompareSortsAddressesWithUsort(): void
    {
        // Given - Unsorted addresses spanning both ends of the space, including a duplicate
        $addresses = \array_map(static fn (string $ip): IPAddress => new IPAddress($ip), [
            '192.168.0.1',
            '255.255.255.255',
            '10.0.0.0',
            '0.0.0.0',
            '9.255.255.255',
            '128.0.0.0',
            '10.0.0.0',
        ]);

        // When
        \usort($addresses, static fn (IPAddress $left, IPAddress $right): int => $left->compare($right));

        // Then
        $this->assertSame([
            '0.0.0.0',
            '9.255.255.255',
            '10.0.0.0',
            '10.0.0.0',
            '128.0.0.0',
            '192.168.0.1',
            '255.255.255.255',
        ], \array_map(static fn (IPAddress $ip): string => $ip->asQuads(), $addresses));
    }

    #[Test]
    #[DataProvider('dataProviderForNext')]
    public function testNextReturnsFollowingAddress(string $ipAddress, string $expected): void
    {
        // Given
        $ip = new IPAddress($ipAddress);

        // When
        $next = $ip->next();

        // Then
        $this->assertSame($expected, $next->asQuads());
    }

    /**
     * @return array<string, array{string, string}>
     */
    public static function dataProviderForNext(): array
    {
        return [
            'within last octet'       => ['10.0.0.1', '10.0.0.2'],
            'carry into third octet'  => ['10.0.0.255', '10.0.1.0'],
            'carry into second octet' => ['10.0.255.255', '10.1.0.0'],
            'carry into first octet'  => ['10.255.255.255', '11.0.0.0'],
            'carry into high bit'     => ['127.255.255.255', '128.0.0.0'],
            'from zero'               => ['0.0.0.0', '0.0.0.1'],
            'up to max'               => ['255.255.255.254', '255.255.255.255'],
        ];
    }

    #[Test]
    #[DataProvider('dataProviderForPrevious')]
    public function testPreviousReturnsPrecedingAddress(string $ipAddress, string $expected): void
    {
        // Given
        $ip = new IPAddress($ipAddress);

        // When
        $previous = $ip->previous();

        // Then
        $this->assertSame($expected, $previous->asQuads());
    }

    /**
     * @return array<string, array{string, string}>
     */
    public static function dataProviderForPrevious(): array
    {
        return [
            'within last octet'        => ['10.0.0.2', '10.0.0.1'],
            'borrow from third octet'  => ['10.0.1.0', '10.0.0.255'],
            'borrow from second octet' => ['10.1.0.0', '10.0.255.255'],
            'borrow from first octet'  => ['11.0.0.0', '10.255.255.255'],
            'borrow from high bit'     => ['128.0.0.0', '127.255.255.255'],
            'from max'                 => ['255.255.255.255', '255.255.255.254'],
            'down to zero'             => ['0.0.0.1', '0.0.0.0'],
        ];
    }

    #[Test]
    public function testNextAndPreviousDoNotMutateReceiver(): void
    {
        // Given
        $ip = new IPAddress('10.0.0.255');

        // When
        $next = $ip->next();
        $previous = $ip->previous();

        // Then
        $this->assertSame(
            ['10.0.0.255', '10.0.1.0', '10.0.0.254'],
            [$ip->asQuads(), $next->asQuads(), $previous->asQuads()]
        );
        $this->assertNotSame($ip, $next);
    }

    #[Test]
    public function testNextThrowsAtMaximumAddress(): void
    {
        // Given
        $ip = new IPAddress('255.255.255.255');

        // Then
        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('Next address would exceed valid IPv4 address range');

        // When
        $ip->next();
    }

    #[Test]
    public function testPreviousThrowsAtMinimumAddress(): void
    {
        // Given
        $ip = new IPAddress('0.0.0.0');

        // Then
        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('Previous address would be below valid IPv4 address range');

        // When
        $ip->previous();
    }
}
