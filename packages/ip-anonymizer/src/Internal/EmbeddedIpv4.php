<?php

declare(strict_types=1);

namespace Phil\IpAnonymizer\Internal;

use Phil\IpAnonymizer\IpAddress;
use Phil\IpAnonymizer\IpFamily;

/**
 * The IPv4 address that an IPv6 address of a transition mechanism carries, so that the same policy applies to an
 * IPv4 address and to its IPv6 representation:
 *
 * - 6to4 (`2002::/16`, RFC 3056) holds the IPv4 address of the client in bits 16 to 47, and often again in its
 *   interface identifier: past `16 + ipv4Prefix` bits, nothing is kept;
 * - Teredo (`2001::/32`, RFC 4380) holds the address of its server in bits 32 to 63, then flags, the port and the
 *   IPv4 address of the client, both obfuscated: past 64 bits, nothing is kept;
 * - the well-known NAT64 prefix (`64:ff9b::/96`, RFC 6052) holds an IPv4 address in its last 32 bits: past
 *   `96 + ipv4Prefix` bits, nothing is kept.
 *
 * An IPv4-mapped address is already read as its IPv4 address by `IpAddress`.
 *
 * @internal
 */
final readonly class EmbeddedIpv4
{
    private const string SIX_TO_FOUR = "\x20\x02";

    private const string TEREDO = "\x20\x01\x00\x00";

    private const string NAT64 = "\x00\x64\xFF\x9B\x00\x00\x00\x00\x00\x00\x00\x00";

    private const int TEREDO_SERVER_BITS = 64;

    /**
     * The IPv4 address of the client of a 6to4 or Teredo address, else `null`.
     */
    public static function clientOf(IpAddress $address): ?IpAddress
    {
        if (IpFamily::V6 !== $address->family) {
            return null;
        }

        if (str_starts_with($address->bytes, self::SIX_TO_FOUR)) {
            return IpAddress::fromBytes(substr($address->bytes, 2, 4));
        }

        if (str_starts_with($address->bytes, self::TEREDO)) {
            return IpAddress::fromBytes(substr($address->bytes, 12) ^ "\xFF\xFF\xFF\xFF");
        }

        return null;
    }

    /**
     * The prefix length to keep of an address: the IPv4 prefix for an IPv4 address, the IPv6 prefix for an IPv6
     * address, shortened so that it keeps no more of an embedded IPv4 address than the IPv4 prefix would.
     */
    public static function prefixLength(IpAddress $address, int $ipv4Prefix, int $ipv6Prefix): int
    {
        if (IpFamily::V4 === $address->family) {
            return $ipv4Prefix;
        }

        if (str_starts_with($address->bytes, self::SIX_TO_FOUR)) {
            return min($ipv6Prefix, 16 + $ipv4Prefix);
        }

        if (str_starts_with($address->bytes, self::TEREDO)) {
            return min($ipv6Prefix, self::TEREDO_SERVER_BITS);
        }

        if (str_starts_with($address->bytes, self::NAT64)) {
            return min($ipv6Prefix, 96 + $ipv4Prefix);
        }

        return $ipv6Prefix;
    }

    /**
     * Every length that `prefixLength()` returns for an IPv6 address, the IPv6 prefix first.
     *
     * @return non-empty-list<int>
     */
    public static function ipv6PrefixLengths(int $ipv4Prefix, int $ipv6Prefix): array
    {
        return [
            $ipv6Prefix,
            min($ipv6Prefix, 16 + $ipv4Prefix),
            min($ipv6Prefix, self::TEREDO_SERVER_BITS),
            min($ipv6Prefix, 96 + $ipv4Prefix),
        ];
    }
}
