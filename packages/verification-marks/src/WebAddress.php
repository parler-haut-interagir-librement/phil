<?php

declare(strict_types=1);

namespace Phil\VerificationMarks;

use Phil\VerificationMarks\Exception\InvalidMark;
use Uri\WhatWg\Url;

/**
 * The web addresses a link mark compares: a profile and the site that links back to it.
 *
 * An address is read as a browser reads it, by the WHATWG parser of PHP: only an absolute `http` or `https` address is
 * kept, without its fragment, and without the one slash that may end its path when it has no query, so that
 * `https://example.org/@ana/` and `https://example.org/@ana` are the same profile.
 */
final class WebAddress
{
    public const int MAX_LENGTH = 2048;

    private function __construct()
    {
    }

    /**
     * The address in its compared form, or null when it is not an absolute `http` or `https` address. A relative address
     * is resolved against the base when one is given.
     */
    public static function normalize(string $address, ?Url $base = null): ?string
    {
        if (\strlen($address) > self::MAX_LENGTH) {
            return null;
        }

        $parsed = Url::parse($address, $base);

        if (!$parsed instanceof Url || !\in_array($parsed->getScheme(), ['http', 'https'], true)) {
            return null;
        }

        $parsed = $parsed->withFragment(null);
        $serialized = $parsed->toAsciiString();

        return null === $parsed->getQuery() && str_ends_with($serialized, '/') ? substr($serialized, 0, -1) : $serialized;
    }

    /**
     * The address in its compared form.
     *
     * @throws InvalidMark when it is not an absolute `http` or `https` address
     */
    public static function of(string $address, string $name): string
    {
        return self::normalize($address) ?? throw InvalidMark::because(\sprintf('%s is an absolute http or https address of %d bytes at most.', $name, self::MAX_LENGTH));
    }
}
