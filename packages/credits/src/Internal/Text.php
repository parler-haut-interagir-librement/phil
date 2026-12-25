<?php

declare(strict_types=1);

namespace Phil\Credits\Internal;

use Normalizer;
use Phil\Credits\Exception\InvalidCredits;
use Uri\WhatWg\Url;

/**
 * The rules every text of the credits follows, so that what is stored reads back the same.
 *
 * @internal
 */
final class Text
{
    public const int MAX_URL = 2048;

    /** Control characters, line separators, and the marks that reorder the text around them. */
    private const string REFUSED = '\p{Cc}\x{2028}\x{2029}\x{202A}-\x{202E}\x{2066}-\x{2069}';

    /** What the eye sees: a name of spaces and joiners alone makes a link without words. */
    private const string VISIBLE = '/[^\p{Z}\p{Cf}\p{Cc}]/u';

    /**
     * Letters, digits, dots, dashes and underscores: an id goes in anchors.
     */
    public static function id(string $id, string $name): string
    {
        if (1 !== preg_match('/^[A-Za-z0-9][A-Za-z0-9._-]{0,63}$/D', $id)) {
            throw InvalidCredits::because(\sprintf('the %s is not an id of letters, digits, dots, dashes and underscores, 64 at most', $name));
        }

        return $id;
    }

    /**
     * A line of UTF-8, trimmed, of `$max` characters at most, in the NFC form: « é » is one character on some devices and
     * two on others, and a name written both ways is one name.
     */
    public static function line(string $text, string $name, int $max): string
    {
        if (1 !== preg_match('/^[^'.self::REFUSED.']*$/Du', $text)) {
            throw InvalidCredits::because(\sprintf('the %s is not a line of UTF-8 without control characters', $name));
        }

        $text = mb_trim((string) Normalizer::normalize($text, Normalizer::FORM_C));

        if (!self::isVisible($text)) {
            throw InvalidCredits::because(\sprintf('the %s is empty', $name));
        }

        if (mb_strlen($text) > $max) {
            throw InvalidCredits::because(\sprintf('the %s is longer than %d characters', $name, $max));
        }

        return $text;
    }

    /**
     * A text of unknown origin made into a line: what `line()` refuses becomes a space, and the end is cut. Empty when
     * nothing of it shows.
     */
    public static function clean(string $text, int $max): string
    {
        $text = preg_replace('/['.self::REFUSED.'\s]+/u', ' ', mb_scrub($text, 'UTF-8')) ?? '';

        $text = mb_trim(mb_substr(mb_trim((string) Normalizer::normalize($text, Normalizer::FORM_C)), 0, $max));

        return self::isVisible($text) ? $text : '';
    }

    private static function isVisible(string $text): bool
    {
        return 1 === preg_match(self::VISIBLE, $text);
    }

    /**
     * An absolute `http` or `https` address without user information, serialized as a browser would.
     */
    public static function url(string $url, string $name): string
    {
        $parsed = \strlen($url) > self::MAX_URL ? null : Url::parse($url);

        if (!$parsed instanceof Url || !\in_array($parsed->getScheme(), ['http', 'https'], true)) {
            throw InvalidCredits::because(\sprintf('the %s is not an http or https address of %d bytes at most', $name, self::MAX_URL));
        }

        if (!\in_array($parsed->getUsername(), [null, ''], true) || !\in_array($parsed->getPassword(), [null, ''], true)) {
            throw InvalidCredits::because(\sprintf('the %s holds a user name or a password', $name));
        }

        $address = $parsed->toAsciiString();

        if (\strlen($address) > self::MAX_URL) {
            throw InvalidCredits::because(\sprintf('the %s is longer than %d bytes once encoded', $name, self::MAX_URL));
        }

        return $address;
    }
}
