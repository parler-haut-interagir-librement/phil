<?php

declare(strict_types=1);

namespace Phil\FraudSignals;

/**
 * The binary forms of an IP address the package compares. Internal.
 *
 * @internal
 */
final class IpAddress
{
    /** The first 12 bytes of an IPv4-mapped IPv6 address, `::ffff:0:0/96`. */
    public const string MAPPED_PREFIX = "\0\0\0\0\0\0\0\0\0\0\xff\xff";

    private function __construct()
    {
    }

    /**
     * The address in binary: 4 bytes for IPv4, 16 for IPv6, an IPv4-mapped IPv6 address being given as its IPv4 form;
     * null when the text is not an address.
     */
    public static function binary(string $ip): ?string
    {
        $binary = self::parse($ip);

        if (null === $binary) {
            return null;
        }

        if (16 === \strlen($binary) && str_starts_with($binary, self::MAPPED_PREFIX)) {
            return substr($binary, 12);
        }

        return $binary;
    }

    /**
     * The address in binary as written, 4 or 16 bytes, or null when the text is not an address; a null byte, which
     * `inet_pton()` refuses with an error, makes it no address.
     */
    public static function parse(string $ip): ?string
    {
        if (str_contains($ip, "\0")) {
            return null;
        }

        $binary = inet_pton($ip);

        return false === $binary ? null : $binary;
    }

    /**
     * The network of a valid address, in text: its /24 in IPv4, its /64 in IPv6.
     */
    public static function network(string $ip): string
    {
        $binary = self::binary($ip) ?? '';

        if (4 === \strlen($binary)) {
            return inet_ntop(substr($binary, 0, 3)."\0").'/24';
        }

        return inet_ntop(substr($binary, 0, 8).str_repeat("\0", 8)).'/64';
    }

    /**
     * The first and last addresses of a network, in binary.
     *
     * @param string $binary an address in binary, 4 or 16 bytes
     * @param int    $prefix the length of the prefix, 0 to 32 or 0 to 128
     *
     * @return array{string, string}
     */
    public static function range(string $binary, int $prefix): array
    {
        $first = '';
        $last = '';
        $length = \strlen($binary);

        for ($byte = 0; $byte < $length; ++$byte) {
            $kept = max(0, min(8, $prefix - $byte * 8));
            $mask = (0xFF00 >> $kept) & 0xFF;
            $value = \ord($binary[$byte]);
            $first .= \chr($value & $mask);
            $last .= \chr(($value & $mask) | (~$mask & 0xFF));
        }

        return [$first, $last];
    }
}
