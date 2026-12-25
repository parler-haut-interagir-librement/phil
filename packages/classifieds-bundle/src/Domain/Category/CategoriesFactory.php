<?php

declare(strict_types=1);

namespace Phil\ClassifiedsBundle\Domain\Category;

use Phil\ClassifiedsBundle\Domain\Exception\InvalidCategory;

/**
 * Reads the categories of the configuration.
 *
 * @internal
 *
 * @phpstan-type FieldConfig array{type: string, label: ?string, required: bool, multiple: bool, choices: array<array-key, string>, min: ?int, max: ?int}
 * @phpstan-type CategoryConfig array{label: ?string, minimum_age: ?int, fields: array<array-key, FieldConfig>, notice: array{links: array<array-key, string>, text: ?string}}
 */
final class CategoriesFactory
{
    public const string CHOICE = 'choice';

    public const string NUMBER = 'number';

    public const string FLAG = 'flag';

    private function __construct()
    {
    }

    /**
     * @param array<array-key, CategoryConfig> $config
     *
     * @throws InvalidCategory
     */
    public static function create(array $config): Categories
    {
        $categories = [];

        foreach ($config as $key => $category) {
            $fields = [];

            foreach ($category['fields'] as $fieldKey => $field) {
                $fields[] = self::field((string) $fieldKey, $field);
            }

            $notice = $category['notice'];
            $categories[] = Category::of(
                (string) $key,
                $category['label'] ?? (string) $key,
                $fields,
                [] === $notice['links'] ? self::noNotice((string) $key, $notice['text']) : RiskNotice::of($notice['links'], $notice['text']),
                $category['minimum_age'],
            );
        }

        return new Categories($categories);
    }

    /**
     * @param FieldConfig $field
     */
    private static function field(string $key, array $field): Field
    {
        $label = $field['label'] ?? $key;

        return match ($field['type']) {
            self::CHOICE => Field::choice($key, $label, $field['choices'], $field['required'], $field['multiple']),
            self::NUMBER => Field::number($key, $label, $field['min'] ?? 0, $field['max'] ?? \PHP_INT_MAX, $field['required']),
            self::FLAG => Field::flag($key, $label, $field['required']),
            default => throw InvalidCategory::because(\sprintf('A field has no type "%s".', $field['type'])),
        };
    }

    private static function noNotice(string $category, ?string $text): null
    {
        return null === $text ? null : throw InvalidCategory::because(\sprintf('The notice of the category "%s" links to no official list.', $category));
    }
}
