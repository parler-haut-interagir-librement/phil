<?php

declare(strict_types=1);

namespace Phil\AccessibilityCheck\Internal;

/**
 * An address as a report quotes it, without what may be proper to one person: a report is kept in logs and shown to
 * people whom a link to unsubscribe, to sign in or to track was not written for.
 *
 * The user information and the query always go, as does all that follows a scheme without a host, such as `mailto:`.
 * A segment of the path, or the fragment, stays only when it reads as words: `/news/autumn-2026` is shown whole,
 * `/leave/UID1234` as `/leave/…`. A name alone in a path reads as a word and stays.
 *
 * @internal
 */
final class LinkAddress
{
    /**
     * Words of letters, and at most four digits in all; digits alone are a year, never a number that may be an
     * identifier. A capital after a small letter is the mark of a random token.
     */
    private const string WORDS = '~^(?=.*\p{L}|(?:19|20)\d\d$)(?!.*\p{Ll}\p{Lu})(?!(?:\D*+\d){5})[-_.]*+(?:(?:[\p{L}\p{M}]{1,24}|\p{L}{1,3}\d|\d++)(?:[-_.]++|$))++$~uD';

    private function __construct()
    {
    }

    public static function shown(string $address): string
    {
        $address = trim((string) preg_replace('/[\x00-\x1F\x7F]++/', '', $address));

        if (1 === preg_match('~^((?:[a-z][a-z0-9+.\-]*+:)?//)(?:[^/\\\\?#]*@)?([^/\\\\?#]*+)(.*+)~i', $address, $match)) {
            return $match[1].$match[2].self::path($match[3]);
        }

        if (1 === preg_match('~^([a-z][a-z0-9+.\-]*+:).~i', $address, $match)) {
            return $match[1].'…';
        }

        return self::path($address);
    }

    /**
     * A text, such as the value of an attribute, with each address in it, relative ones included, shown so.
     */
    public static function in(string $text): string
    {
        return (string) preg_replace_callback(
            '~[^\s"\'()<>]*[^\s"\'()<>,;]~',
            static fn (array $match): string => 1 === preg_match('~[/?@]~', $match[0]) ? self::shown($match[0]) : $match[0],
            $text,
        );
    }

    private static function path(string $rest): string
    {
        $parts = explode('#', $rest, 2);
        $fragment = $parts[1] ?? null;
        $parts = explode('?', $parts[0]);
        $query = $parts[1] ?? null;

        return implode('/', array_map(self::words(...), explode('/', $parts[0])))
            .(null === $query ? '' : '?'.('' === $query ? '' : '…'))
            .(null === $fragment ? '' : '#'.self::words($fragment));
    }

    private static function words(string $segment): string
    {
        return '' === trim($segment, '.') || 1 === preg_match(self::WORDS, rawurldecode($segment)) ? $segment : '…';
    }
}
