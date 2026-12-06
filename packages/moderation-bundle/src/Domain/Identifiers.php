<?php

declare(strict_types=1);

namespace Phil\ModerationBundle\Domain;

use Phil\ModerationBundle\Domain\Exception\InvalidModeration;
use Symfony\Component\Uid\Uuid;

/**
 * The identifiers of the records of the bundle — 32 lowercase hexadecimal characters, random — and the names of its
 * codes: a lowercase letter, then up to 63 lowercase letters, digits, hyphens and underscores.
 */
final class Identifiers
{
    /** The longest identifier: a UUID in RFC 9562 form, 36 characters. */
    public const int LENGTH = 36;

    /**
     * An identifier: a lowercase UUID in RFC 9562 form, or the 32 lowercase hexadecimal characters of one made before
     * 0.4.0.
     */
    public const string PATTERN = '/^(?:[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}|[0-9a-f]{32})$/D';

    public const string CODE = '/^[a-z][a-z0-9_-]{0,63}$/D';

    private function __construct()
    {
    }

    /**
     * A new identifier: a UUID v7, 36 characters ordered by creation time.
     */
    public static function generate(): string
    {
        return Uuid::v7()->toRfc4122();
    }

    public static function check(string $id, string $what): string
    {
        if (1 !== preg_match(self::PATTERN, $id)) {
            throw InvalidModeration::because(\sprintf('%s is identified by a lowercase UUID, or 32 lowercase hexadecimal characters.', $what));
        }

        return $id;
    }

    public static function code(string $code, string $what): string
    {
        if (1 !== preg_match(self::CODE, $code)) {
            throw InvalidModeration::because(\sprintf('"%s" is not %s: a lowercase letter, then up to 63 lowercase letters, digits, hyphens and underscores.', $code, $what));
        }

        return $code;
    }

    /**
     * The text trimmed, `null` when it is empty, refused when it is longer than the limit.
     */
    public static function text(?string $text, int $limit, string $what): ?string
    {
        $text = null === $text ? '' : trim($text);

        if (mb_strlen($text) > $limit) {
            throw InvalidModeration::because(\sprintf('%s has at most %d characters.', $what, $limit));
        }

        return '' === $text ? null : $text;
    }
}
