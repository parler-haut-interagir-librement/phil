<?php

declare(strict_types=1);

namespace Phil\CustomFields;

use Phil\CustomFields\Exception\InvalidDefinition;

/**
 * A named group of fields applied together: automatically to every record of the categories it names, or on request
 * to any record. A course category "Workplace safety" brings its certification fields; a product type brings its
 * sizes and materials.
 */
final readonly class Kit
{
    public const int MAX_CATEGORIES = 1_000;

    /**
     * @param string       $name       lowercase letters, digits, `_`, `-` and `.`, from a letter or a digit, 64
     *                                 characters at most
     * @param list<Field>  $fields     the fields the kit brings, in display order
     * @param list<string> $categories the categories it applies to automatically, as the application identifies them;
     *                                 none for a kit applied on request only
     *
     * @throws InvalidDefinition when the name, a field or a category is not valid
     */
    public function __construct(
        public string $name,
        public string $label,
        public array $fields,
        public array $categories = [],
    ) {
        if (1 !== preg_match('/^[a-z0-9][a-z0-9_.-]{0,63}$/D', $name)) {
            throw InvalidDefinition::because('A kit name is lowercase letters, digits, "_", "-" and ".", from a letter or a digit, 64 characters at most.', null, $name);
        }

        if ('' === trim($label) || !mb_check_encoding($label, 'UTF-8') || mb_strlen($label, 'UTF-8') > Field::MAX_LABEL) {
            throw InvalidDefinition::because(\sprintf('A kit label is UTF-8 text of 1 to %d characters.', Field::MAX_LABEL), null, $name);
        }

        if ([] === $fields || \count($fields) > FieldSet::MAX_FIELDS) {
            throw InvalidDefinition::because(\sprintf('A kit brings from 1 to %d fields.', FieldSet::MAX_FIELDS), null, $name);
        }

        if (\count($categories) > self::MAX_CATEGORIES || \count(array_unique($categories)) !== \count($categories)) {
            throw InvalidDefinition::because(\sprintf('A kit names at most %d categories, each once.', self::MAX_CATEGORIES), null, $name);
        }

        foreach ($categories as $category) {
            if ('' === $category || \strlen($category) > Field::MAX_LABEL) {
                throw InvalidDefinition::because(\sprintf('A category is 1 to %d bytes.', Field::MAX_LABEL), null, $name);
            }
        }
    }

    /**
     * Whether the kit applies automatically to a record of one of these categories.
     *
     * @param list<string> $categories the record's category and the categories above it
     */
    public function appliesTo(array $categories): bool
    {
        return [] !== array_intersect($this->categories, $categories);
    }
}
