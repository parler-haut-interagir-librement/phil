<?php

declare(strict_types=1);

namespace Phil\ActivitypubBundle\Application\Signature;

/**
 * The `Content-Digest` header of RFC 9530, which binds an RFC 9421 signature to the body.
 */
final readonly class ContentDigest
{
    /** The algorithms RFC 9530 registers as active; a digest of another one proves nothing and is left out. */
    private const array ALGORITHMS = ['sha-256' => 'sha256', 'sha-512' => 'sha512'];

    private const string MEMBER = '([a-z*][a-z0-9_.*-]*+)=:([A-Za-z0-9+\/]*+={0,2}+):';

    private function __construct()
    {
    }

    public static function of(string $body): string
    {
        return 'sha-256=:'.self::digest('sha256', $body).':';
    }

    /**
     * Whether the header holds at least one digest of a known algorithm, and every one of those is the body's.
     */
    public static function matches(string $header, string $body): bool
    {
        if (1 !== preg_match('/^'.self::MEMBER.'(?:[ \t]*,[ \t]*'.self::MEMBER.')*$/D', $header)) {
            return false;
        }

        preg_match_all('/'.self::MEMBER.'/', $header, $members, \PREG_SET_ORDER);
        $known = array_filter($members, static fn (array $member): bool => isset(self::ALGORITHMS[$member[1]]));

        return [] !== $known && array_all($known, static fn (array $member): bool => hash_equals(self::digest(self::ALGORITHMS[$member[1]], $body), $member[2]));
    }

    private static function digest(string $algorithm, string $body): string
    {
        return sodium_bin2base64(hash($algorithm, $body, true), \SODIUM_BASE64_VARIANT_ORIGINAL);
    }
}
