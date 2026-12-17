<?php

declare(strict_types=1);

namespace Phil\ShareLinksBundle\Infrastructure\Http;

use Phil\ShareLinks\Exception\InvalidShareLink;
use Phil\ShareLinks\TokenHasher;

/**
 * The path segment of a link: its token, after an optional readable prefix and a dot, as in
 * `/s/press-kit.{token}`. The prefix is decorative and checked by nothing: only the token opens the link. A dot never
 * appears in a token, so the two never mix.
 */
final class LinkAddress
{
    /**
     * The route requirement of the segment.
     */
    public const string REQUIREMENT = '(?:[a-z0-9-]{1,80}\.)?[A-Za-z0-9_-]{43}';

    private const int TOKEN_LENGTH = 43;

    private function __construct()
    {
    }

    /**
     * @throws InvalidShareLink when the token or the prefix breaks its form
     */
    public static function of(string $token, ?string $prefix = null): string
    {
        if (!TokenHasher::isWellFormed($token)) {
            throw InvalidShareLink::because('a token is 43 characters of base64url');
        }

        $prefix = self::prefix($prefix);

        return null === $prefix ? $token : $prefix.'.'.$token;
    }

    /**
     * Checks a readable prefix before its link is created; an empty one is none.
     *
     * @param ?string $prefix lowercase words of letters and digits joined by hyphens, at most 80 characters
     *
     * @throws InvalidShareLink when the prefix breaks its form
     */
    public static function prefix(?string $prefix): ?string
    {
        if (null === $prefix || '' === $prefix) {
            return null;
        }

        if (\strlen($prefix) > 80 || 1 !== preg_match('/\A[a-z0-9]+(?:-[a-z0-9]+)*\z/', $prefix)) {
            throw InvalidShareLink::because('a readable prefix is lowercase words of letters and digits joined by hyphens, at most 80 characters');
        }

        return $prefix;
    }

    public static function tokenOf(string $address): string
    {
        return substr($address, -self::TOKEN_LENGTH);
    }
}
