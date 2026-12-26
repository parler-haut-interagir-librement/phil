<?php

declare(strict_types=1);

namespace Phil\ActivitypubBundle\Domain\ValueObject;

use DateMalformedStringException;
use DateTimeImmutable;
use JsonException;
use Phil\ActivitypubBundle\Domain\Exception\InvalidDocument;

/**
 * The reading of a JSON-LD document sent by another server, by its compacted form only: the bundle does not expand
 * JSON-LD, as no server of the Fediverse requires it.
 */
final readonly class Document
{
    private function __construct()
    {
    }

    /**
     * @return array<array-key, mixed>
     *
     * @throws InvalidDocument when the text is not a JSON object
     */
    public static function decode(string $json): array
    {
        try {
            $document = json_decode($json, true, 32, \JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            throw InvalidDocument::notJson();
        }

        if (!\is_array($document) || array_is_list($document)) {
            throw InvalidDocument::notJson();
        }

        return $document;
    }

    /**
     * The address a property holds, written as text or as an object with an `id`, as `actor` and `object` may be.
     *
     * @param array<array-key, mixed> $document
     *
     * @throws InvalidDocument when the property is missing or holds no https address
     */
    public static function address(array $document, string $property): Address
    {
        $value = $document[$property] ?? null;

        if (\is_array($value)) {
            $value = $value['id'] ?? null;
        }

        if (!\is_string($value)) {
            throw InvalidDocument::missing($property);
        }

        return Address::of($value, $property);
    }

    /**
     * @param array<array-key, mixed> $document
     *
     * @throws InvalidDocument when the property is present and holds no https address
     */
    public static function optionalAddress(array $document, string $property): ?Address
    {
        return \array_key_exists($property, $document) ? self::address($document, $property) : null;
    }

    /**
     * The moment a property holds, null when it is absent. A date nobody can read is refused rather than left out: the
     * expiry of a key must not vanish with a typing error.
     *
     * @param array<array-key, mixed> $document
     *
     * @throws InvalidDocument when the property is present and is not an RFC 3339 date
     */
    public static function instant(array $document, string $property): ?DateTimeImmutable
    {
        $value = $document[$property] ?? null;

        if (null === $value) {
            return null;
        }

        if (!\is_string($value) || 1 !== preg_match('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}(?::\d{2}(?:\.\d{1,9})?)?(?:Z|[+-]\d{2}:\d{2})$/D', $value)) {
            throw InvalidDocument::notADate($property);
        }

        try {
            return new DateTimeImmutable($value);
        } catch (DateMalformedStringException) {
            throw InvalidDocument::notADate($property);
        }
    }

    /**
     * The addresses of an audience, `to` or `cc`, written as one text or as a list; what is not text is left out.
     * The public collection may be written `as:Public` or `Public` (ActivityPub, section 5.6): it is given back whole.
     *
     * @param array<array-key, mixed> $document
     *
     * @return list<string>
     */
    public static function audience(array $document, string $property): array
    {
        $value = $document[$property] ?? [];

        return array_values(array_map(
            static fn (string $address): string => \in_array($address, ['as:Public', 'Public'], true) ? Activity::PUBLIC : $address,
            array_filter(\is_array($value) ? $value : [$value], \is_string(...)),
        ));
    }
}
