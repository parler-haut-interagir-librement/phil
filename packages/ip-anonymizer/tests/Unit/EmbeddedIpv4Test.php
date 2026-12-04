<?php

declare(strict_types=1);

namespace Phil\IpAnonymizer\Tests\Unit;

use Phil\IpAnonymizer\Internal\EmbeddedIpv4;
use Phil\IpAnonymizer\IpAddress;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(EmbeddedIpv4::class)]
final class EmbeddedIpv4Test extends TestCase
{
    /**
     * @return iterable<string, array{string, ?string}>
     */
    public static function clients(): iterable
    {
        yield '6to4' => ['2002:c000:27b::1', '192.0.2.123'];
        yield '6to4 with the IPv4 address in its interface identifier' => ['2002:cb00:7107:1::cb00:7107', '203.0.113.7'];
        yield 'Teredo of RFC 4380' => ['2001:0:4136:e378:8000:63bf:3fff:fdd2', '192.0.2.45'];
        yield 'Teredo of a private client' => ['2001:0:4136:e378:8000:63bf:f57f:fefe', '10.128.1.1'];
        yield 'past 6to4' => ['2003::1', null];
        yield 'past Teredo' => ['2001:1::1', null];
        yield 'NAT64' => ['64:ff9b::c000:201', null];
        yield 'global unicast' => ['2001:db8::1', null];
        yield 'IPv4 that starts like 6to4' => ['32.2.192.0', null];
        yield 'IPv4 that starts like Teredo' => ['32.1.0.0', null];
    }

    #[DataProvider('clients')]
    public function testFindsTheIpv4AddressOfTheClient(string $address, ?string $client): void
    {
        self::assertSame($client, EmbeddedIpv4::clientOf(IpAddress::parse($address))?->toString());
    }

    /**
     * @return iterable<string, array{string, int, int, int}>
     */
    public static function prefixLengths(): iterable
    {
        yield 'IPv4' => ['192.0.2.1', 24, 48, 24];
        yield 'IPv4 that starts like 6to4' => ['32.2.192.0', 20, 48, 20];
        yield 'IPv4 that starts like Teredo' => ['32.1.0.0', 20, 48, 20];
        yield 'global unicast' => ['2001:db8::1', 24, 48, 48];
        yield '6to4 past the IPv4 prefix' => ['2002:c000:27b::1', 24, 48, 40];
        yield '6to4 within the IPv4 prefix' => ['2002:c000:27b::1', 24, 32, 32];
        yield '6to4 at the IPv4 prefix' => ['2002:c000:27b::1', 16, 32, 32];
        yield 'Teredo past its server' => ['2001:0:4136:e378:8000:63bf:3fff:fdd2', 24, 128, 64];
        yield 'Teredo within its server' => ['2001:0:4136:e378:8000:63bf:3fff:fdd2', 24, 48, 48];
        yield 'NAT64 past the IPv4 prefix' => ['64:ff9b::c000:27b', 24, 128, 120];
        yield 'NAT64 within the IPv4 prefix' => ['64:ff9b::c000:27b', 24, 112, 112];
        yield 'past NAT64' => ['64:ff9b:0:0:0:1::1', 24, 128, 128];
    }

    #[DataProvider('prefixLengths')]
    public function testShortensThePrefixToKeepNoMoreOfTheIpv4Address(string $address, int $ipv4Prefix, int $ipv6Prefix, int $length): void
    {
        self::assertSame($length, EmbeddedIpv4::prefixLength(IpAddress::parse($address), $ipv4Prefix, $ipv6Prefix));
    }

    public function testListsEveryIpv6LengthItReturns(): void
    {
        self::assertSame([128, 40, 64, 120], EmbeddedIpv4::ipv6PrefixLengths(24, 128));
        self::assertSame([32, 32, 32, 32], EmbeddedIpv4::ipv6PrefixLengths(24, 32));
    }
}
