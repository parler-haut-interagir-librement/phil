<?php

declare(strict_types=1);

namespace Phil\CarpoolBundle\Domain;

use DateTimeImmutable;
use DateTimeZone;
use Exception;
use Phil\CarpoolBundle\Domain\Enum\Refusal;
use Phil\CarpoolBundle\Domain\Exception\InputRefused;
use Symfony\Component\Uid\Uuid;

/**
 * The rules every value kept goes through.
 *
 * @internal
 */
final class Text
{
    /** The longest identifier of a member, in bytes. */
    public const int MAX_MEMBER = 191;

    /**
     * A single line, trimmed, its control characters and its invisible direction marks removed.
     *
     * @throws InputRefused when it is empty or longer than the bound
     */
    public static function line(string $value, int $max): string
    {
        $line = mb_check_encoding($value, 'UTF-8') ? trim(preg_replace('/[\p{Cc}\p{Zl}\p{Zp}\x{202A}-\x{202E}\x{2066}-\x{2069}]+/u', ' ', $value) ?? '') : '';

        if ('' === $line || mb_strlen($line) > $max) {
            throw InputRefused::because(Refusal::Line, ['%max%' => $max]);
        }

        return $line;
    }

    /**
     * A text of several lines, its line ends made `\n`.
     *
     * @throws InputRefused when it is empty, is not UTF-8 or is longer than the bound
     */
    public static function text(string $value, int $max): string
    {
        $text = mb_check_encoding($value, 'UTF-8') ? str_replace(["\r\n", "\r"], "\n", $value) : '';
        $text = trim(preg_replace('/[^\P{Cc}\n\t]+|[\x{202A}-\x{202E}\x{2066}-\x{2069}]+/u', '', $text) ?? '');

        if ('' === $text || mb_strlen($text) > $max) {
            throw InputRefused::because(Refusal::Text, ['%max%' => $max]);
        }

        return $text;
    }

    /**
     * An identifier the application gives an event.
     *
     * @throws InputRefused
     */
    public static function identifier(string $value): string
    {
        return 1 === preg_match('/^[A-Za-z0-9][A-Za-z0-9._-]{0,63}$/D', $value) ? $value : throw InputRefused::because(Refusal::Identifier);
    }

    /**
     * The stable identifier the application gives a member: 1 to 191 bytes of printable UTF-8.
     *
     * @throws InputRefused
     */
    public static function member(string $value): string
    {
        if ('' === trim($value) || \strlen($value) > self::MAX_MEMBER || !mb_check_encoding($value, 'UTF-8') || 1 === preg_match('/\p{C}/u', $value)) {
            throw InputRefused::because(Refusal::Identifier);
        }

        return $value;
    }

    /**
     * What a member is searched by: two identifiers that differ by a letter's case stay two members under a collation
     * that ignores it.
     */
    public static function memberKey(string $member): string
    {
        return hash('sha256', $member);
    }

    /**
     * @throws InputRefused
     */
    public static function uuid(string $value): string
    {
        return Uuid::isValid($value) ? strtolower($value) : throw InputRefused::because(Refusal::Identifier);
    }

    /**
     * @throws InputRefused
     */
    public static function timezone(string $value): DateTimeZone
    {
        if (\strlen($value) > 64 || str_contains($value, "\0")) {
            throw InputRefused::because(Refusal::Timezone);
        }

        try {
            return new DateTimeZone($value);
        } catch (Exception) {
            throw InputRefused::because(Refusal::Timezone);
        }
    }

    /**
     * The instant as the tables keep it: in UTC, to the second.
     */
    public static function utc(DateTimeImmutable $moment): DateTimeImmutable
    {
        return $moment->setTimezone(new DateTimeZone('UTC'))->setMicrosecond(0);
    }
}
