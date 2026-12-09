<?php

declare(strict_types=1);

namespace Phil\TimelineBundle\Domain;

use Phil\TimelineBundle\Domain\Exception\InvalidTimeline;
use Uri\WhatWg\Url;

/**
 * The rules every value of the package keeps: identifiers, texts and addresses.
 */
final class Rules
{
    public const int MAX_ID_LENGTH = 64;

    public const int MAX_TITLE_LENGTH = 200;

    public const int MAX_SUMMARY_LENGTH = 1000;

    public const int MAX_URL_LENGTH = 2048;

    private const string ID_PATTERN = '/^[A-Za-z0-9][A-Za-z0-9._:-]{0,63}$/D';

    private function __construct()
    {
    }

    /**
     * An identifier: a letter or a digit, then up to 63 letters, digits, ".", "_", ":" or "-".
     *
     * @throws InvalidTimeline when it is not one
     */
    public static function id(string $id, string $what): string
    {
        if (1 !== preg_match(self::ID_PATTERN, $id)) {
            throw InvalidTimeline::because(\sprintf('The identifier of %s is a letter or a digit, then up to 63 letters, digits, ".", "_", ":" or "-".', $what));
        }

        return $id;
    }

    /**
     * A text that is not blank, trimmed, of valid UTF-8 and at most as long as given, in characters.
     *
     * @throws InvalidTimeline when it is blank, not UTF-8 or too long
     */
    public static function text(string $text, int $maxLength, string $what): string
    {
        $text = trim($text);

        if ('' === $text || !mb_check_encoding($text, 'UTF-8') || mb_strlen($text, 'UTF-8') > $maxLength) {
            throw InvalidTimeline::because(\sprintf('%s is a text of 1 to %d characters, in UTF-8.', ucfirst($what), $maxLength));
        }

        return $text;
    }

    /**
     * An address a page may link to: a path of the site, `/…`, or an absolute `http` or `https` address. A
     * `javascript:` address, a path that starts with `//` and an address with a backslash are refused.
     *
     * @throws InvalidTimeline when it is none of them
     */
    public static function url(string $url): string
    {
        $valid = '' !== $url && \strlen($url) <= self::MAX_URL_LENGTH && !str_contains($url, '\\') && 1 !== preg_match('/[\x00-\x20\x7F]/', $url);

        if ($valid && str_starts_with($url, '/')) {
            $valid = !str_starts_with($url, '//');
        } elseif ($valid) {
            $valid = \in_array(Url::parse($url)?->getScheme(), ['http', 'https'], true);
        }

        if (!$valid) {
            throw InvalidTimeline::because('An address is a path of the site, starting with a single "/", or an http or https address, without spaces nor backslashes.');
        }

        return $url;
    }
}
