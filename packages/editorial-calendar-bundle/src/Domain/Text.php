<?php

declare(strict_types=1);

namespace Phil\EditorialCalendarBundle\Domain;

use DateTimeImmutable;
use DateTimeZone;
use Phil\EditorialCalendar\AuthorId;
use Phil\EditorialCalendar\Exception\InvalidItem;
use Phil\EditorialCalendarBundle\Domain\Enum\Refusal;
use Phil\EditorialCalendarBundle\Domain\Exception\InputRefused;
use Phil\Resource\InvalidResource;
use Phil\Resource\ResourceReference;
use Symfony\Component\Uid\Uuid;

/**
 * The rules every value kept goes through.
 *
 * @internal
 */
final class Text
{
    public const int MAX_TITLE = 500;

    public const int MAX_LANGUAGE = 30;

    public const int MAX_NAME = 128;

    /**
     * A title: one line, trimmed, its control characters and its invisible direction marks removed.
     *
     * @throws InputRefused when it is empty or longer than 500 characters
     */
    public static function title(string $value): string
    {
        $line = mb_check_encoding($value, 'UTF-8') ? trim(preg_replace('/[\p{Cc}\p{Zl}\p{Zp}\x{202A}-\x{202E}\x{2066}-\x{2069}]+/u', ' ', $value) ?? '') : '';

        if ('' === $line || mb_strlen($line) > self::MAX_TITLE) {
            throw InputRefused::because(Refusal::Line, ['%max%' => self::MAX_TITLE]);
        }

        return $line;
    }

    /**
     * @throws InputRefused
     */
    public static function uuid(string $value): string
    {
        return Uuid::isValid($value) ? strtolower($value) : throw InputRefused::because(Refusal::Identifier);
    }

    /**
     * A language tag as phil/editorial-calendar takes it, `fr` or `fr-CA`.
     *
     * @throws InputRefused
     */
    public static function language(string $value): string
    {
        $tag = trim($value);

        return 1 === preg_match('/^[a-z]{2,3}(?:-[A-Za-z0-9]{2,8}){0,3}\z/', $tag) ? $tag : throw InputRefused::because(Refusal::Language);
    }

    /**
     * @throws InputRefused when it is not a stable identifier, an email address for instance
     */
    public static function author(string $value): AuthorId
    {
        try {
            return new AuthorId(trim($value));
        } catch (InvalidItem $invalidItem) {
            throw InputRefused::because(Refusal::Author, previous: $invalidItem);
        }
    }

    /**
     * The section of the site, a blank one read as none.
     *
     * @throws InputRefused
     */
    public static function section(?string $value): ?string
    {
        $section = trim((string) $value);

        return match (true) {
            '' === $section => null,
            1 === preg_match('/^[A-Za-z0-9._:-]{1,128}\z/', $section) => $section,
            default => throw InputRefused::because(Refusal::Section),
        };
    }

    /**
     * The content written `kind:identifier`, a blank one read as none.
     *
     * @throws InputRefused
     */
    public static function content(?string $value): ?ResourceReference
    {
        $reference = trim((string) $value);

        if ('' === $reference) {
            return null;
        }

        try {
            $content = ResourceReference::fromString($reference);
        } catch (InvalidResource $invalidResource) {
            throw InputRefused::because(Refusal::Content, previous: $invalidResource);
        }

        return 1 === preg_match('/^[^\p{Cc}]+\z/u', $content->id) ? $content : throw InputRefused::because(Refusal::Content);
    }

    /**
     * The instant as the tables keep it: in UTC, to the second.
     */
    public static function utc(DateTimeImmutable $moment): DateTimeImmutable
    {
        return $moment->setTimezone(new DateTimeZone('UTC'))->setMicrosecond(0);
    }
}
