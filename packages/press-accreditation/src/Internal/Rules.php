<?php

declare(strict_types=1);

namespace Phil\PressAccreditation\Internal;

use DateTimeImmutable;
use DateTimeZone;
use Phil\PressAccreditation\Exception\InvalidAccreditation;
use Phil\Url\Exception\InvalidUrl;
use Phil\Url\Url;

/**
 * The rules every part of a desk shares: ids, texts, links, days and moments.
 *
 * @internal
 */
final class Rules
{
    /**
     * An id as an application gives it, a UUID or a number among them: ASCII letters, digits, `-` and `_`, 1 to 64
     * characters, starting with a letter or a digit. Applicants and reviewers are named by the application's opaque
     * ids, never by an e-mail address, which the desk has no use for.
     *
     * @return non-empty-string
     *
     * @throws InvalidAccreditation when the id breaks the rule
     */
    public static function id(string $id, string $what): string
    {
        if (1 !== preg_match('/^[A-Za-z0-9][A-Za-z0-9_-]{0,63}$/D', $id)) {
            throw InvalidAccreditation::because(\sprintf('the id of %s, "%s", is not 1 to 64 letters, digits, "-" or "_"', $what, $id));
        }

        return $id;
    }

    /**
     * A text on one line: runs of white space become one space and the ends are trimmed.
     *
     * @return non-empty-string
     *
     * @throws InvalidAccreditation when the text is not UTF-8, holds a control character, is empty, or is longer than
     *                              its maximum
     */
    public static function text(string $text, string $what, int $maximum): string
    {
        if (!mb_check_encoding($text, 'UTF-8')) {
            throw InvalidAccreditation::because(\sprintf('%s is not UTF-8', $what));
        }

        $text = trim((string) preg_replace('/\s+/u', ' ', $text));

        if (1 === preg_match('/\p{Cc}/u', $text)) {
            throw InvalidAccreditation::because(\sprintf('%s holds a control character', $what));
        }

        if ('' === $text) {
            throw InvalidAccreditation::because(\sprintf('%s is empty', $what));
        }

        if (mb_strlen($text) > $maximum) {
            throw InvalidAccreditation::because(\sprintf('%s is longer than %d characters', $what, $maximum));
        }

        return $text;
    }

    /**
     * A public web page, read by phil/url as a browser reads it and kept in its normal form, so that the same page
     * given twice is one link: `http` or `https`, a public host, no user or password. The library never fetches it.
     *
     * @throws InvalidAccreditation when the link breaks the rule
     */
    public static function url(string $url, string $what): string
    {
        try {
            return Url::fromString($url)->toString();
        } catch (InvalidUrl $invalidUrl) {
            throw InvalidAccreditation::because(\sprintf('%s is not a public web address: %s', $what, $invalidUrl->getMessage()));
        }
    }

    /**
     * The calendar day the moment falls on where it was given, at midnight UTC: an end given late in the evening in
     * Montréal stays on that day.
     */
    public static function day(DateTimeImmutable $moment): DateTimeImmutable
    {
        return new DateTimeImmutable($moment->format('Y-m-d'), new DateTimeZone('UTC'));
    }

    /**
     * The moment to the second, with its offset: what the history keeps and the stored form writes.
     */
    public static function moment(DateTimeImmutable $moment): DateTimeImmutable
    {
        return $moment->setTime((int) $moment->format('G'), (int) $moment->format('i'), (int) $moment->format('s'));
    }
}
