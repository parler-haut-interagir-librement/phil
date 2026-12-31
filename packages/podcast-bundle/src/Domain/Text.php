<?php

declare(strict_types=1);

namespace Phil\PodcastBundle\Domain;

use DateTimeImmutable;
use DateTimeZone;
use Phil\PodcastBundle\Domain\Enum\Refusal;
use Phil\PodcastBundle\Domain\Exception\InputRefused;
use Phil\Url\Exception\UrlException;
use Phil\Url\Url;
use Symfony\Component\Uid\Uuid;

/**
 * The rules every value kept goes through.
 *
 * @internal
 */
final class Text
{
    public const int MAX_SLUG = 100;

    public const int MAX_LANGUAGE = 35;

    public const int MAX_GUID = 2048;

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
     *
     * @throws InputRefused
     */
    public static function optionalLine(?string $value, int $max): ?string
    {
        return '' === trim((string) $value) ? null : self::line((string) $value, $max);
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
     * As `text()`, a blank one read as none.
     *
     * @throws InputRefused
     */
    public static function optionalText(?string $value, int $max): ?string
    {
        return '' === trim((string) $value) ? null : self::text((string) $value, $max);
    }

    /**
     * What names a podcast or an episode in its addresses: lowercase ASCII letters, digits and single hyphens.
     *
     * @throws InputRefused
     */
    public static function slug(string $value): string
    {
        return \strlen($value) <= self::MAX_SLUG && 1 === preg_match('/^[a-z0-9]+(?:-[a-z0-9]+)*$/D', $value) ? $value : throw InputRefused::because(Refusal::Slug, ['%max%' => self::MAX_SLUG]);
    }

    /**
     * @throws InputRefused
     */
    public static function uuid(string $value): string
    {
        return Uuid::isValid($value) ? strtolower($value) : throw InputRefused::because(Refusal::Identifier);
    }

    /**
     * The `guid` an episode has in another feed, kept to the letter: the applications compare it as it is.
     *
     * @throws InputRefused
     */
    public static function guid(string $value): string
    {
        return mb_check_encoding($value, 'UTF-8') && mb_strlen($value) <= self::MAX_GUID && 1 === preg_match('/^[^\p{Cc}]*[^\p{Cc}\s][^\p{Cc}]*$/Du', $value) ? $value : throw InputRefused::because(Refusal::Identifier);
    }

    /**
     * A BCP 47 language tag, `fr-CA`, its extensions and its private part included, `fr-CA-x-local`.
     *
     * @throws InputRefused
     */
    public static function language(string $value): string
    {
        return \strlen($value) <= self::MAX_LANGUAGE && 1 === preg_match('/^[A-Za-z]{2,3}(?:-[A-Za-z0-9]{2,8})*(?:-[A-WYZa-wyz0-9](?:-[A-Za-z0-9]{2,8})+)*(?:-[Xx](?:-[A-Za-z0-9]{1,8})+)?$/D', $value) ? $value : throw InputRefused::because(Refusal::Language);
    }

    /**
     * An `http` or `https` address on a public host name, in the canonical form of `phil/url`.
     *
     * @throws InputRefused
     */
    public static function address(string $value): string
    {
        try {
            return Url::fromString($value)->toString();
        } catch (UrlException $urlException) {
            throw InputRefused::because(Refusal::Link, previous: $urlException);
        }
    }

    /**
     * @throws InputRefused
     */
    public static function optionalAddress(?string $value): ?string
    {
        return '' === trim((string) $value) ? null : self::address((string) $value);
    }

    /**
     * @template T
     *
     * @param list<T> $values
     *
     * @return list<T>
     *
     * @throws InputRefused when there are more than the bound
     */
    public static function atMost(array $values, int $max): array
    {
        return \count($values) <= $max ? $values : throw InputRefused::because(Refusal::TooMany, ['%max%' => $max]);
    }

    /**
     * The instant as the tables keep it: in UTC, to the second.
     */
    public static function utc(DateTimeImmutable $moment): DateTimeImmutable
    {
        return $moment->setTimezone(new DateTimeZone('UTC'))->setMicrosecond(0);
    }
}
