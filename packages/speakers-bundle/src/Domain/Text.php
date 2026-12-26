<?php

declare(strict_types=1);

namespace Phil\SpeakersBundle\Domain;

use DateTimeImmutable;
use DateTimeZone;
use Exception;
use Phil\SpeakersBundle\Domain\Enum\Refusal;
use Phil\SpeakersBundle\Domain\Exception\InputRefused;
use Symfony\Component\Uid\Uuid;

/**
 * The rules every value kept goes through.
 *
 * @internal
 */
final class Text
{
    public const int MAX_NAME = 120;

    public const int MAX_LOCALE = 16;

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
     * As `line()`, a blank one read as none.
     */
    public static function optionalLine(?string $value, int $max): ?string
    {
        return '' === trim((string) $value) ? null : self::line((string) $value, $max);
    }

    /**
     * A text of several lines, its line ends made `\n`; a blank one is none.
     *
     * @throws InputRefused when it is not UTF-8 or is longer than the bound
     */
    public static function optionalText(?string $value, int $max): ?string
    {
        if ('' === trim((string) $value)) {
            return null;
        }

        if (!mb_check_encoding((string) $value, 'UTF-8')) {
            throw InputRefused::because(Refusal::Text, ['%max%' => $max]);
        }

        $text = str_replace(["\r\n", "\r"], "\n", (string) $value);
        $text = trim(preg_replace('/[^\P{Cc}\n\t]+|[\x{202A}-\x{202E}\x{2066}-\x{2069}]+/u', '', $text) ?? '');

        if (mb_strlen($text) > $max) {
            throw InputRefused::because(Refusal::Text, ['%max%' => $max]);
        }

        return '' === $text ? null : $text;
    }

    /**
     * An identifier of the application: an event, a session.
     *
     * @throws InputRefused
     */
    public static function identifier(string $value): string
    {
        return 1 === preg_match('/^[A-Za-z0-9][A-Za-z0-9._-]{0,63}$/D', $value) ? $value : throw InputRefused::because(Refusal::Identifier);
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
    public static function locale(?string $value): ?string
    {
        if (null === $value || '' === $value) {
            return null;
        }

        return \strlen($value) <= self::MAX_LOCALE && 1 === preg_match('/^[a-z]{2,3}(?:[_-][A-Za-z0-9]{2,8}){0,2}$/D', $value) ? $value : throw InputRefused::because(Refusal::Locale);
    }

    /**
     * @throws InputRefused
     */
    public static function timezone(string $value): DateTimeZone
    {
        try {
            return \strlen($value) <= 64 ? new DateTimeZone($value) : throw InputRefused::because(Refusal::Timezone);
        } catch (InputRefused $refused) {
            throw $refused;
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
