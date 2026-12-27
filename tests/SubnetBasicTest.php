<?php

declare(strict_types=1);

namespace IPv4\Tests;

use IPv4\IPAddress;
use IPv4\Subnet;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;

class SubnetBasicTest extends \PHPUnit\Framework\TestCase
{
    #[Test]
    public function testLibraryRequires64BitPhp(): void
    {
        // Given - This test documents and enforces the 64-bit requirement

        // When / Then
        $this->assertSame(8, \PHP_INT_SIZE, 'IPv4 Subnet Calculator requires 64-bit PHP');
    }

    #[Test]
    #[DataProvider('dataProviderForIpAddresses')]
    public function testGetIpAddress(string $given_ip_address, int $network_size): void
    {
        // Given
        $sub = new Subnet($given_ip_address, $network_size);

        // When
        $ip_address = $sub->ipAddress()->asQuads();

        // Then
        $this->assertSame($given_ip_address, $ip_address);
    }

    #[Test]
    #[DataProvider('dataProviderForIpAddresses')]
    public function testGetNetworkSize(string $ip_address, int $given_network_size): void
    {
        // Given
        $sub = new Subnet($ip_address, $given_network_size);

        // When
        $network_size = $sub->networkSize();

        // Then
        $this->assertSame($given_network_size, $network_size);
    }

    #[Test]
    #[DataProvider('dataProviderForIpAddresses')]
    public function testGetCidrNotation(string $ip_address, int $given_network_size, string $expectedCidrNotation): void
    {
        // Given
        $sub = new Subnet($ip_address, $given_network_size);

        // When
        $cidrNotation = $sub->cidr();

        // Then
        $this->assertSame($expectedCidrNotation, $cidrNotation);
    }

    #[Test]
    #[DataProvider('dataProviderForNetworkCidr')]
    public function testGetNetworkCidrReturnsCanonicalForm(
        string $inputIp,
        int $networkSize,
        string $expectedNetworkCidr
    ): void {
        // Given - A subnet with an arbitrary IP within the subnet
        $sub = new Subnet($inputIp, $networkSize);

        // When - Getting the canonical network CIDR notation
        $networkCidr = $sub->networkCidr();

        // Then - Should always return the network address with prefix
        $this->assertSame($expectedNetworkCidr, $networkCidr);
    }

    #[Test]
    #[DataProvider('dataProviderForNetworkCidrEquality')]
    public function testNetworkCidrProducesIdenticalStringsForEqualSubnets(
        string $ip1,
        string $ip2,
        int $networkSize
    ): void {
        // Given - Two different IPs in the same subnet
        $subnet1 = new Subnet($ip1, $networkSize);
        $subnet2 = new Subnet($ip2, $networkSize);

        // When - Getting canonical network CIDR
        $networkCidr1 = $subnet1->networkCidr();
        $networkCidr2 = $subnet2->networkCidr();

        // Then - Should be identical strings
        $this->assertSame($networkCidr1, $networkCidr2);
        $this->assertTrue($subnet1->equals($subnet2));
    }

    #[Test]
    #[DataProvider('dataProviderForNetworkCidrEquality')]
    public function testCidrPreservesInputIpWhileNetworkCidrIsCanonical(
        string $ip1,
        string $ip2,
        int $networkSize
    ): void {
        // Given - Two different IPs in the same subnet
        $subnet1 = new Subnet($ip1, $networkSize);
        $subnet2 = new Subnet($ip2, $networkSize);
        $parsed = Subnet::fromCidr("{$ip1}/{$networkSize}");
        $fromAddress = new Subnet(new IPAddress($ip1), $networkSize);

        // When - Getting CIDR notation
        $cidr1 = $subnet1->cidr();
        $cidr2 = $subnet2->cidr();

        // Then - cidr() should preserve input IPs (different strings)
        $this->assertSame("{$ip1}/{$networkSize}", $cidr1);
        $this->assertSame("{$ip2}/{$networkSize}", $cidr2);
        $this->assertNotSame($cidr1, $cidr2);
        $this->assertSame($ip1, $subnet1->ipAddress()->asQuads());

        // And every construction path retains the same input IP
        $this->assertSame($cidr1, $parsed->cidr());
        $this->assertSame($cidr1, $fromAddress->cidr());
        $this->assertTrue($subnet1->equals($parsed));
        $this->assertTrue($subnet1->equals($fromAddress));

        // But networkCidr() should be identical
        $this->assertSame($subnet1->networkCidr(), $subnet2->networkCidr());
    }

    #[Test]
    #[DataProvider('dataProviderForEquals')]
    public function testEqualsComparesNetworkAddressAndPrefix(string $cidr1, string $cidr2, bool $expected): void
    {
        // Given
        $subnet1 = Subnet::fromCidr($cidr1);
        $subnet2 = Subnet::fromCidr($cidr2);

        // When
        $equals = $subnet1->equals($subnet2);
        $reverseEquals = $subnet2->equals($subnet1);

        // Then - Result is as expected and symmetric
        $this->assertSame($expected, $equals);
        $this->assertSame($expected, $reverseEquals);
    }

    #[Test]
    #[DataProvider('dataProviderForComparison')]
    public function testCompareOrdersNetworkThenPrefix(string $leftCidr, string $rightCidr, int $expected): void
    {
        // Given
        $left = Subnet::fromCidr($leftCidr);
        $right = Subnet::fromCidr($rightCidr);

        // When
        $comparison = $left->compare($right);
        $reverse = $right->compare($left);

        // Then
        $this->assertSame($expected, $comparison);
        $this->assertSame(-$expected, $reverse);
        $this->assertSame($expected === 0, $left->equals($right));
    }

    /**
     * @return array<string, array{string, string, int}>
     */
    public static function dataProviderForComparison(): array
    {
        return [
            'identical networks'          => ['192.168.1.0/24', '192.168.1.0/24', 0],
            'equal host-bit networks'     => ['192.168.1.200/24', '192.168.1.1/24', 0],
            'equal root inputs'           => ['255.255.255.255/0', '0.0.0.0/0', 0],
            'equal point-to-point inputs' => ['192.0.2.7/31', '192.0.2.6/31', 0],
            'equal singleton inputs'      => ['255.255.255.255/32', '255.255.255.255/32', 0],
            'broader at equal start'      => ['10.0.0.0/8', '10.0.0.0/16', -1],
            'narrower at equal start'     => ['10.0.0.0/16', '10.0.0.0/8', 1],
            'network before prefix'       => ['10.0.0.0/32', '11.0.0.0/8', -1],
            'numeric before lexical'      => ['2.0.0.0/8', '10.0.0.0/8', -1],
            'first singleton pair'        => ['0.0.0.0/32', '0.0.0.1/32', -1],
            'first link before singleton' => ['0.0.0.1/31', '0.0.0.0/32', -1],
            'first singleton after link'  => ['0.0.0.0/32', '0.0.0.1/31', 1],
            'last link before last host'  => ['255.255.255.255/31', '255.255.255.255/32', -1],
            'last link at equal start'    => ['255.255.255.254/31', '255.255.255.254/32', -1],
            'maximum after minimum'       => ['255.255.255.255/32', '0.0.0.0/32', 1],
            'first link before last link' => ['0.0.0.1/31', '255.255.255.255/31', -1],
            'root before first half'      => ['255.255.255.255/0', '0.0.0.0/1', -1],
            'root before first host'      => ['255.255.255.255/0', '0.0.0.0/32', -1],
            'host bits do not order'      => ['10.255.255.255/8', '10.0.1.5/16', -1],
        ];
    }

    #[Test]
    public function testCompareSortsSubnetsIntoExplicitCanonicalOrder(): void
    {
        // Given
        $subnets = \array_map(static fn (string $cidr): Subnet => Subnet::fromCidr($cidr), [
            '255.255.255.255/32',
            '10.0.0.1/16',
            '0.0.0.0/32',
            '192.0.2.7/31',
            '255.255.255.255/0',
            '10.255.255.255/8',
            '0.0.0.1/31',
            '2.0.0.1/8',
            '192.0.2.7/32',
            '255.255.255.255/31',
            '0.0.0.1/32',
        ]);

        // When
        \usort($subnets, static fn (Subnet $left, Subnet $right): int => $left->compare($right));

        // Then
        $this->assertSame([
            '0.0.0.0/0',
            '0.0.0.0/31',
            '0.0.0.0/32',
            '0.0.0.1/32',
            '2.0.0.0/8',
            '10.0.0.0/8',
            '10.0.0.0/16',
            '192.0.2.6/31',
            '192.0.2.7/32',
            '255.255.255.254/31',
            '255.255.255.255/32',
        ], \array_map(static fn (Subnet $subnet): string => $subnet->networkCidr(), $subnets));
    }

    #[Test]
    public function testCompareSatisfiesTotalOrderingInvariants(): void
    {
        // Given - A bounded collection containing equal networks and boundary prefixes
        $subnets = \array_map(static fn (string $cidr): Subnet => Subnet::fromCidr($cidr), [
            '255.255.255.255/0',
            '0.0.0.1/1',
            '0.0.0.1/31',
            '0.0.0.0/32',
            '0.0.0.1/32',
            '2.0.0.1/8',
            '10.255.255.255/8',
            '10.0.0.0/8',
            '10.0.0.1/16',
            '192.0.2.6/31',
            '192.0.2.7/31',
            '192.0.2.7/32',
            '255.255.255.254/31',
            '255.255.255.254/32',
            '255.255.255.255/32',
        ]);

        // When / Then - Check the relation for every pair and ordered triple
        foreach ($subnets as $left) {
            foreach ($subnets as $middle) {
                $comparison = $left->compare($middle);
                $this->assertContains($comparison, [-1, 0, 1]);
                $this->assertSame(-$comparison, $middle->compare($left));
                $this->assertSame($comparison === 0, $left->equals($middle));

                foreach ($subnets as $right) {
                    $this->assertFalse(
                        $comparison <= 0 && $middle->compare($right) <= 0 && $left->compare($right) > 0,
                        "{$left->cidr()} <= {$middle->cidr()} <= {$right->cidr()} but not transitively"
                    );
                }
            }
        }
    }

    /**
     * @return array<string, array{string, int, string}>
     */
    public static function dataProviderForNetworkCidr(): array
    {
        return [
            'class C with host IP' => ['192.168.1.100', 24, '192.168.1.0/24'],
            'class C with network IP' => ['192.168.1.0', 24, '192.168.1.0/24'],
            'class C with broadcast IP' => ['192.168.1.255', 24, '192.168.1.0/24'],
            'slash 16 with host IP' => ['10.20.30.40', 16, '10.20.0.0/16'],
            'slash 8 with host IP' => ['172.25.100.200', 8, '172.0.0.0/8'],
            'slash 30 with host IP' => ['203.0.113.14', 30, '203.0.113.12/30'],
            'slash 31 point-to-point first' => ['192.0.2.0', 31, '192.0.2.0/31'],
            'slash 31 point-to-point second' => ['192.0.2.1', 31, '192.0.2.0/31'],
            'slash 32 single host' => ['8.8.8.8', 32, '8.8.8.8/32'],
            'slash 0 entire IPv4 space' => ['123.45.67.89', 0, '0.0.0.0/0'],
        ];
    }

    /**
     * @return array<string, array{string, string, int}>
     */
    public static function dataProviderForNetworkCidrEquality(): array
    {
        return [
            'slash 24 different hosts'          => ['192.168.1.100', '192.168.1.1', 24],
            'slash 16 different hosts'          => ['10.20.30.40', '10.20.50.60', 16],
            'slash 30 different hosts'          => ['203.0.113.13', '203.0.113.14', 30],
            'slash 31 both IPs'                 => ['192.0.2.0', '192.0.2.1', 31],
            'slash 31 first and second IPs'     => ['0.0.0.0', '0.0.0.1', 31],
            'slash 31 last and second-last IPs' => ['255.255.255.254', '255.255.255.255', 31],
            'slash 0 different hosts'           => ['0.0.0.1', '255.255.255.255', 0],
        ];
    }

    /**
     * @return array<string, array{string, string, bool}>
     */
    public static function dataProviderForEquals(): array
    {
        return [
            'identical'                                     => ['192.168.1.0/24', '192.168.1.0/24', true],
            'different input IPs normalize to same network' => ['192.168.1.100/24', '192.168.1.200/24', true],
            'same network different prefix'                 => ['10.0.0.0/8', '10.0.0.0/16', false],
            'same prefix different network'                 => ['192.168.1.0/24', '192.168.2.0/24', false],
            'different network and prefix'                  => ['192.168.1.0/24', '172.16.0.0/12', false],
            'slash 31 both IPs normalize to same network'   => ['192.0.2.0/31', '192.0.2.1/31', true],
            'slash 31 adjacent networks'                    => ['192.0.2.0/31', '192.0.2.2/31', false],
            'slash 32 same host'                            => ['8.8.8.8/32', '8.8.8.8/32', true],
            'slash 32 different hosts'                      => ['8.8.8.8/32', '8.8.8.9/32', false],
            'slash 32 versus slash 31 same network address' => ['192.0.2.0/32', '192.0.2.0/31', false],
            'slash 0 any input IP'                          => ['0.0.0.0/0', '255.255.255.255/0', true],
            'slash 0 versus slash 1'                        => ['0.0.0.0/0', '0.0.0.0/1', false],
        ];
    }

    /**
     * @return array[] [ip_address, network_size, CIDR notation]
     */
    public static function dataProviderForIpAddresses(): array
    {
        return [
            ['10.0.0.1', 0, '10.0.0.1/0'],
            ['192.168.112.203', 1, '192.168.112.203/1'],
            ['192.168.84.233', 2, '192.168.84.233/2'],
            ['10.10.122.113', 3, '10.10.122.113/3'],
            ['255.255.255.255', 4, '255.255.255.255/4'],
            ['192.168.112.207', 5, '192.168.112.207/5'],
            ['192.128.0.1', 6, '192.128.0.1/6'],
            ['128.0.0.0', 7, '128.0.0.0/7'],
            ['235.90.125.222', 8, '235.90.125.222/8'],
            ['208.153.158.185', 9, '208.153.158.185/9'],
            ['99.107.189.17', 10, '99.107.189.17/10'],
            ['233.126.142.167', 11, '233.126.142.167/11'],
            ['205.39.43.86', 12, '205.39.43.86/12'],
            ['158.114.74.115', 13, '158.114.74.115/13'],
            ['127.132.3.128', 14, '127.132.3.128/14'],
            ['243.73.87.101', 15, '243.73.87.101/15'],
            ['176.103.67.129', 16, '176.103.67.129/16'],
            ['190.113.28.0', 17, '190.113.28.0/17'],
            ['204.243.103.224', 18, '204.243.103.224/18'],
            ['203.247.20.148', 19, '203.247.20.148/19'],
            ['15.254.55.4', 20, '15.254.55.4/20'],
            ['96.245.55.29', 21, '96.245.55.29/21'],
            ['88.102.195.7', 22, '88.102.195.7/22'],
            ['144.60.195.68', 23, '144.60.195.68/23'],
            ['189.191.237.105', 24, '189.191.237.105/24'],
            ['98.79.29.150', 25, '98.79.29.150/25'],
            ['56.5.145.126', 26, '56.5.145.126/26'],
            ['80.170.127.173', 27, '80.170.127.173/27'],
            ['92.123.10.117', 28, '92.123.10.117/28'],
            ['88.52.155.198', 29, '88.52.155.198/29'],
            ['230.233.123.40', 30, '230.233.123.40/30'],
            ['254.17.211.42', 31, '254.17.211.42/31'],
            ['57.51.231.108', 32, '57.51.231.108/32'],
        ];
    }

    #[Test]
    #[DataProvider('dataProviderForBadIpAddresses')]
    public function testConstructorExceptionOnBadIPAddress(string $ip_address): void
    {
        // Then
        $this->expectException(\InvalidArgumentException::class);

        // When
        $sub = new Subnet($ip_address, 24);
    }

    /**
     * @return string[][] [ip_address]
     */
    public static function dataProviderForBadIpAddresses(): array
    {
        return [
            ['-1.168.3.4'],
            ['256.168.3.4'],
            ['555.444.333.222'],
        ];
    }

    #[Test]
    #[DataProvider('dataProviderForBadNetworkSize')]
    public function testConstructorExceptionOnBadNetworkSize(int $network_size): void
    {
        // Then
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage("Network size must be between 0 and 32, got {$network_size}");

        // When
        $sub = new Subnet('192.168.112.203', $network_size);
    }

    /**
     * @return int[][] [network_size]
     */
    public static function dataProviderForBadNetworkSize(): array
    {
        return [
            [-2],
            [-1],
            [33],
            [34],
            [89394839],
        ];
    }

    #[Test]
    #[DataProvider('dataProviderForIpAddresses')]
    public function testConstructorFromIPAddressMatchesConstructorFromString(
        string $ipAddress,
        int $networkSize,
        string $cidr
    ): void {
        // Given
        $fromString = new Subnet($ipAddress, $networkSize);

        // When
        $fromIPAddress = new Subnet(new IPAddress($ipAddress), $networkSize);

        // Then - The input IP is preserved and the subnets are equal
        $this->assertSame($cidr, $fromIPAddress->cidr());
        $this->assertSame($fromString->networkCidr(), $fromIPAddress->networkCidr());
        $this->assertTrue($fromIPAddress->equals($fromString));
    }

    #[Test]
    #[DataProvider('dataProviderForNetworkAlignment')]
    public function testIsNetworkAddressChecksOriginalInput(string $cidr, bool $expected): void
    {
        // Given
        $subnet = Subnet::fromCidr($cidr);

        // When
        $aligned = $subnet->isNetworkAddress();

        // Then
        $this->assertSame($expected, $aligned);
        $this->assertSame($cidr, $subnet->cidr());
    }

    /**
     * @return array<string, array{string, bool}>
     */
    public static function dataProviderForNetworkAlignment(): array
    {
        return [
            'aligned /24'       => ['192.168.1.0/24', true],
            'host /24'          => ['192.168.1.50/24', false],
            'root zero'         => ['0.0.0.0/0', true],
            'root first host'   => ['0.0.0.1/0', false],
            'root ordinary IP'  => ['192.168.1.50/0', false],
            'root maximum'      => ['255.255.255.255/0', false],
            'first even /31'    => ['0.0.0.0/31', true],
            'first odd /31'     => ['0.0.0.1/31', false],
            'ordinary even /31' => ['192.0.2.6/31', true],
            'ordinary odd /31'  => ['192.0.2.7/31', false],
            'last even /31'     => ['255.255.255.254/31', true],
            'last odd /31'      => ['255.255.255.255/31', false],
            'zero /32'          => ['0.0.0.0/32', true],
            'ordinary /32'      => ['192.0.2.7/32', true],
            'maximum /32'       => ['255.255.255.255/32', true],
        ];
    }

    #[Test]
    #[DataProvider('dataProviderForStrictNetworkCidrs')]
    public function testFromNetworkCidrAcceptsAlignedInputs(string $cidr): void
    {
        // Given
        $permissive = Subnet::fromCidr($cidr);

        // When
        $strict = Subnet::fromNetworkCidr($cidr);

        // Then
        $this->assertSame($cidr, $strict->cidr());
        $this->assertSame($cidr, $strict->networkCidr());
        $this->assertSame($permissive->ipAddress()->asQuads(), $strict->ipAddress()->asQuads());
        $this->assertTrue($strict->equals($permissive));
        $this->assertTrue($strict->isNetworkAddress());
    }

    /**
     * @return array<string, array{string}>
     */
    public static function dataProviderForStrictNetworkCidrs(): array
    {
        return [
            'aligned /24'       => ['192.168.1.0/24'],
            'root'              => ['0.0.0.0/0'],
            'first even /31'    => ['0.0.0.0/31'],
            'ordinary even /31' => ['192.0.2.6/31'],
            'last even /31'     => ['255.255.255.254/31'],
            'zero /32'          => ['0.0.0.0/32'],
            'ordinary /32'      => ['192.0.2.7/32'],
            'maximum /32'       => ['255.255.255.255/32'],
        ];
    }

    #[Test]
    #[DataProvider('dataProviderForHostCidrs')]
    public function testFromNetworkCidrRejectsHostBits(string $cidr): void
    {
        // Given - Valid CIDR syntax with an unaligned input address

        // Then
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage("Invalid network CIDR: host bits are set in '{$cidr}'");

        // When
        Subnet::fromNetworkCidr($cidr);
    }

    /**
     * @return array<string, array{string}>
     */
    public static function dataProviderForHostCidrs(): array
    {
        return [
            'host /24'         => ['192.168.1.50/24'],
            'root first host'  => ['0.0.0.1/0'],
            'root ordinary IP' => ['192.168.1.50/0'],
            'root maximum'     => ['255.255.255.255/0'],
            'first odd /31'    => ['0.0.0.1/31'],
            'ordinary odd /31' => ['192.0.2.7/31'],
            'last odd /31'     => ['255.255.255.255/31'],
        ];
    }

    #[Test]
    #[DataProvider('dataProviderForLeadingZeroPrefix')]
    #[DataProvider('dataProviderForMalformedSignedPrefix')]
    public function testFromNetworkCidrPreservesMalformedPrefixDiagnostics(string $cidr): void
    {
        // Given - The same malformed prefixes accepted by neither factory

        // Then
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage("Invalid CIDR notation: prefix must be an integer in '{$cidr}'");

        // When
        Subnet::fromNetworkCidr($cidr);
    }

    #[Test]
    #[DataProvider('dataProviderForOversizedPrefix')]
    public function testFromNetworkCidrPreservesOutOfRangePrefixDiagnostics(string $cidr): void
    {
        // Given - The original prefix spelling must survive validation

        // Then
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage("Invalid CIDR notation: prefix must be between 0 and 32 in '{$cidr}'");

        // When
        Subnet::fromNetworkCidr($cidr);
    }

    #[Test]
    #[DataProvider('dataProviderForMalformedNetworkCidrs')]
    public function testFromNetworkCidrPreservesSyntaxDiagnostics(string $cidr, string $expectedMessage): void
    {
        // Given - Syntax validation must precede the alignment check

        // Then
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage($expectedMessage);

        // When
        Subnet::fromNetworkCidr($cidr);
    }

    /**
     * @return array<string, array{string, string}>
     */
    public static function dataProviderForMalformedNetworkCidrs(): array
    {
        return [
            'missing slash'                => ['192.168.1.0', "Invalid CIDR notation: missing '/' in '192.168.1.0'"],
            'multiple slashes'             => [
                '192.168.1.0/24/extra',
                "Invalid CIDR notation: multiple '/' found in '192.168.1.0/24/extra'",
            ],
            'empty prefix'                 => ['192.168.1.0/', "Invalid CIDR notation: prefix must be an integer in '192.168.1.0/'"],
            'whitespace prefix'            => [
                '192.168.1.0/ 24',
                "Invalid CIDR notation: prefix must be an integer in '192.168.1.0/ 24'",
            ],
            'fractional prefix'            => [
                '192.168.1.0/24.0',
                "Invalid CIDR notation: prefix must be an integer in '192.168.1.0/24.0'",
            ],
            'alphabetic prefix'            => [
                '192.168.1.0/abc',
                "Invalid CIDR notation: prefix must be an integer in '192.168.1.0/abc'",
            ],
            'invalid address'              => ['999.0.0.0/24', "Invalid IPv4 address: '999.0.0.0'"],
            'leading-zero address'         => ['192.168.001.0/24', "Invalid IPv4 address: '192.168.001.0'"],
            'empty address'                => ['/24', "Invalid IPv4 address: ''"],
            'prefix syntax before address' => [
                'invalid/abc',
                "Invalid CIDR notation: prefix must be an integer in 'invalid/abc'",
            ],
            'prefix range before address'  => [
                'invalid/33',
                "Invalid CIDR notation: prefix must be between 0 and 32 in 'invalid/33'",
            ],
            'prefix before host bits'      => [
                '192.168.1.50/024',
                "Invalid CIDR notation: prefix must be an integer in '192.168.1.50/024'",
            ],
        ];
    }

    /* ************************** *
     * fromCidr() validation tests
     * ************************** */

    #[Test]
    public function testFromCidrThrowsExceptionWhenSlashIsMissing(): void
    {
        // Given - A CIDR string with no slash
        $cidr = '192.168.1.0';

        // Then
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage("missing '/'");

        // When
        Subnet::fromCidr($cidr);
    }

    #[Test]
    public function testFromCidrThrowsExceptionWhenMultipleSlashesPresent(): void
    {
        // Given - A CIDR string with multiple slashes
        $cidr = '192.168.1.0/24/extra';

        // Then
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage("multiple '/'");

        // When
        Subnet::fromCidr($cidr);
    }

    /**
     * @param string $head            Start of the CIDR
     * @param string $repeated        Character repeated after it
     * @param int    $count           Number of repetitions
     * @param string $expectedMessage Exception message, quoting at most 512 bytes of the input
     */
    #[Test]
    #[DataProvider('dataProviderForOversizedCidr')]
    public function testFromCidrRejectsOversizedInputWithoutExhaustingMemory(
        string $head,
        string $repeated,
        int $count,
        string $expectedMessage
    ): void {
        // Given - A child PHP process with a fixed 64 MiB memory limit, so the result does not depend on this suite's
        //         memory use, and a fatal error fails this test instead of aborting the suite
        // And - It parses a CIDR of several MiB and prints the exception message only if it is short
        $script = <<<'PHP'
            require $argv[1];
            try {
                \IPv4\Subnet::fromCidr($argv[2] . \str_repeat($argv[3], (int) $argv[4]));
                echo 'no exception';
            } catch (\InvalidArgumentException $e) {
                echo \strlen($e->getMessage()) <= 1024 ? $e->getMessage() : 'message quotes the whole input';
            }
            PHP;
        $command = [
            \PHP_BINARY,
            '-d', 'memory_limit=64M',
            '-d', 'display_errors=stdout',
            '-d', 'log_errors=0',
            '-r', $script,
            '--', __DIR__ . '/bootstrap.php', $head, $repeated, (string) $count,
        ];

        // When
        $process = \proc_open($command, [1 => ['pipe', 'w']], $pipes);
        $this->assertNotFalse($process);
        $output = \stream_get_contents($pipes[1]);
        \fclose($pipes[1]);
        $exitCode = \proc_close($process);

        // Then
        $this->assertSame($expectedMessage, \trim((string) $output));
        $this->assertSame(0, $exitCode);
    }

    /**
     * @return array<string, array{string, string, int, string}> [head, repeated, count, expectedMessage]
     */
    public static function dataProviderForOversizedCidr(): array
    {
        return [
            // An unbounded split would expand 8 MiB of slashes to an array of about 256 MiB
            'many slashes' => [
                '',
                '/',
                8 * 1024 * 1024,
                "Invalid CIDR notation: multiple '/' found in '" . \str_repeat('/', 512) . "...'",
            ],
            // Peaks near 48 MiB: the input and explode()'s copy of its prefix (22 MiB each), plus the autoloader; copying
            // the prefix again to validate it, or quoting the whole input in the message, would need about 70 MiB
            'long negative prefix' => [
                '0.0.0.0/-',
                '1',
                22 * 1024 * 1024,
                "Invalid CIDR notation: prefix must be between 0 and 32 in '0.0.0.0/-" . \str_repeat('1', 503) . "...'",
            ],
        ];
    }

    /**
     * @param string $cidr
     * @param string $expectedMessage
     */
    #[Test]
    #[DataProvider('dataProviderForLongInvalidCidr')]
    public function testFromCidrQuotesAtMost512BytesOfInvalidInput(string $cidr, string $expectedMessage): void
    {
        // Given - Invalid CIDR input longer than 512 bytes

        // Then - The message quotes its first 512 bytes, then "..."
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessageMatches('/\A' . \preg_quote($expectedMessage, '/') . '\z/');

        // When
        Subnet::fromCidr($cidr);
    }

    #[Test]
    public function testFromCidrAcceptsValidCidrUnderRestrictivePcreBacktrackLimit(): void
    {
        // Given - A PCRE backtrack limit too low for even a short pattern to match
        // And - No assertion runs until it is restored, since PHPUnit itself relies on PCRE
        $originalLimit = \ini_set('pcre.backtrack_limit', '1');
        if ($originalLimit === false) {
            $this->markTestSkipped('Cannot change pcre.backtrack_limit');
        }

        // When
        try {
            $subnet = Subnet::fromCidr('192.0.2.0/24');
        } finally {
            \ini_set('pcre.backtrack_limit', $originalLimit);
        }

        // Then
        $this->assertSame('192.0.2.0/24', $subnet->cidr());
    }

    /**
     * @return array<string, array{string, string}> [cidr, expectedMessage]
     */
    public static function dataProviderForLongInvalidCidr(): array
    {
        $digits = \str_repeat('1', 600);

        return [
            'missing slash'       => [$digits, "Invalid CIDR notation: missing '/' in '" . \str_repeat('1', 512) . "...'"],
            'multiple slashes'    => ["0.0.0.0/1/{$digits}", "Invalid CIDR notation: multiple '/' found in '0.0.0.0/1/" . \str_repeat('1', 502) . "...'"],
            'non-integer prefix'  => ["0.0.0.0/x{$digits}", "Invalid CIDR notation: prefix must be an integer in '0.0.0.0/x" . \str_repeat('1', 503) . "...'"],
            'out-of-range prefix' => ["0.0.0.0/{$digits}", "Invalid CIDR notation: prefix must be between 0 and 32 in '0.0.0.0/" . \str_repeat('1', 504) . "...'"],
            'negative prefix'     => ["0.0.0.0/-{$digits}", "Invalid CIDR notation: prefix must be between 0 and 32 in '0.0.0.0/-" . \str_repeat('1', 503) . "...'"],
            'invalid address'     => ["{$digits}/24", "Invalid IPv4 address: '" . \str_repeat('1', 512) . "...'"],
            'letter after digits' => ['0.0.0.0/' . \str_repeat('1', 2 * 1024 * 1024) . 'x', "Invalid CIDR notation: prefix must be an integer in '0.0.0.0/" . \str_repeat('1', 504) . "...'"],
            'exactly 512 bytes'   => ['0.0.0.0/' . \str_repeat('1', 504), "Invalid CIDR notation: prefix must be between 0 and 32 in '0.0.0.0/" . \str_repeat('1', 504) . "'"],
        ];
    }

    #[Test]
    public function testFromCidrThrowsExceptionWhenPrefixIsNotAnInteger(): void
    {
        // Given - A CIDR string with non-integer prefix
        $cidr = '192.168.1.0/abc';

        // Then
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('prefix must be an integer');

        // When
        Subnet::fromCidr($cidr);
    }

    #[Test]
    public function testFromCidrThrowsExceptionWhenPrefixIsEmpty(): void
    {
        // Given - A CIDR string with empty prefix
        $cidr = '192.168.1.0/';

        // Then
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('prefix must be an integer');

        // When
        Subnet::fromCidr($cidr);
    }

    /**
     * @param string $cidr
     */
    #[Test]
    #[DataProvider('dataProviderForWhitespaceOrFractionalPrefix')]
    public function testFromCidrThrowsExceptionWhenPrefixIsWhitespaceOrFractional(string $cidr): void
    {
        // Given - A CIDR string whose prefix is not a plain integer

        // Then
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage("Invalid CIDR notation: prefix must be an integer in '{$cidr}'");

        // When
        Subnet::fromCidr($cidr);
    }

    /**
     * @return array[] [cidr]
     */
    public static function dataProviderForWhitespaceOrFractionalPrefix(): array
    {
        return [
            'whitespace prefix' => ['192.168.1.0/ 24'],
            'trailing newline'  => ["192.168.1.0/24\n"],
            'fractional prefix' => ['192.168.1.0/24.0'],
        ];
    }

    /**
     * @param string $cidr
     * @param string $expectedMessage
     */
    #[Test]
    #[DataProvider('dataProviderForInvalidAddressOrPrefixPrecedence')]
    public function testFromCidrReportsInvalidAddressAndValidatesPrefixFirst(string $cidr, string $expectedMessage): void
    {
        // Given - A CIDR string with an invalid address, and possibly an invalid prefix too

        // Then - Prefix syntax and range are reported before the address
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage($expectedMessage);

        // When
        Subnet::fromCidr($cidr);
    }

    /**
     * @return array<string, array{string, string}>
     */
    public static function dataProviderForInvalidAddressOrPrefixPrecedence(): array
    {
        return [
            'invalid address'              => ['999.0.0.0/24', "Invalid IPv4 address: '999.0.0.0'"],
            'leading-zero address'         => ['192.168.001.0/24', "Invalid IPv4 address: '192.168.001.0'"],
            'empty address'                => ['/24', "Invalid IPv4 address: ''"],
            'prefix syntax before address' => ['invalid/abc', "Invalid CIDR notation: prefix must be an integer in 'invalid/abc'"],
            'prefix range before address'  => ['invalid/33', "Invalid CIDR notation: prefix must be between 0 and 32 in 'invalid/33'"],
        ];
    }

    /**
     * @param string $cidr
     */
    #[Test]
    #[DataProvider('dataProviderForLeadingZeroPrefix')]
    public function testFromCidrThrowsExceptionWhenPrefixHasLeadingZeros(string $cidr): void
    {
        // Given - A CIDR string whose prefix has leading zeros, matching IPAddress's rejection of them

        // Then
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('prefix must be an integer');

        // When
        Subnet::fromCidr($cidr);
    }

    /**
     * @return array[] [cidr]
     */
    public static function dataProviderForLeadingZeroPrefix(): array
    {
        return [
            'zero-padded /24' => ['192.168.1.0/024'],
            'zero-padded /0'  => ['0.0.0.0/00'],
            'zero-padded /8'  => ['10.0.0.0/08'],
            'zero-padded /31' => ['10.0.0.0/031'],
            'zero-padded /32' => ['10.0.0.1/032'],
        ];
    }

    /**
     * @param string $cidr
     */
    #[Test]
    #[DataProvider('dataProviderForMalformedSignedPrefix')]
    public function testFromCidrThrowsExceptionWhenSignedPrefixIsNotAnInteger(string $cidr): void
    {
        // Given - A CIDR string whose prefix has a minus sign but no valid unsigned integer after it

        // Then - It is reported as malformed rather than out of range
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('prefix must be an integer');

        // When
        Subnet::fromCidr($cidr);
    }

    /**
     * @return array[] [cidr]
     */
    public static function dataProviderForMalformedSignedPrefix(): array
    {
        return [
            'bare minus'         => ['192.168.1.0/-'],
            'double minus'       => ['192.168.1.0/--5'],
            'zero-padded minus'  => ['192.168.1.0/-05'],
            'minus then letters' => ['192.168.1.0/-abc'],
            'plus sign'          => ['192.168.1.0/+24'],
        ];
    }

    /**
     * @param string $cidr
     */
    #[Test]
    #[DataProvider('dataProviderForOversizedPrefix')]
    public function testFromCidrThrowsExceptionReportingInputWhenPrefixIsOutOfRange(string $cidr): void
    {
        // Given - A CIDR string whose prefix is negative or exceeds 32, including one too large to fit in an int

        // Then - The message quotes the input as typed rather than a clamped integer
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage("Invalid CIDR notation: prefix must be between 0 and 32 in '{$cidr}'");

        // When
        Subnet::fromCidr($cidr);
    }

    /**
     * @return array[] [cidr]
     */
    public static function dataProviderForOversizedPrefix(): array
    {
        return [
            '/33'                         => ['192.168.1.0/33'],
            '/100'                        => ['192.168.1.0/100'],
            '/-1'                         => ['192.168.1.0/-1'],
            '/-24'                        => ['192.168.1.0/-24'],
            '/-0'                         => ['192.168.1.0/-0'],
            'beyond PHP_INT_MAX'          => ['192.168.1.0/99999999999999999999'],
            'overflows to INF'            => ['192.168.1.0/' . \str_repeat('9', 309)],
            'overflows to INF at 0.0.0.0' => ['0.0.0.0/' . \str_repeat('9', 309)],
        ];
    }

    /**
     * @param string $cidr
     * @param int    $expectedPrefix
     */
    #[Test]
    #[DataProvider('dataProviderForCanonicalPrefix')]
    public function testFromCidrAcceptsCanonicalPrefix(string $cidr, int $expectedPrefix): void
    {
        // Given - A CIDR string with a canonical decimal prefix

        // When
        $subnet = Subnet::fromCidr($cidr);

        // Then
        $this->assertSame($expectedPrefix, $subnet->networkSize());
    }

    /**
     * @return array[] [cidr, expectedPrefix]
     */
    public static function dataProviderForCanonicalPrefix(): array
    {
        return [
            '/0'  => ['0.0.0.0/0', 0],
            '/8'  => ['10.0.0.0/8', 8],
            '/10' => ['100.64.0.0/10', 10],
            '/20' => ['10.0.0.0/20', 20],
            '/30' => ['10.0.0.0/30', 30],
            '/31' => ['10.0.0.0/31', 31],
            '/32' => ['10.0.0.1/32', 32],
        ];
    }
}
