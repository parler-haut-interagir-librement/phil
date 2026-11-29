<?php

declare(strict_types=1);

namespace Phil\CustomFieldsBundle\Infrastructure\Twig;

use Phil\CustomFields\Audience;
use Phil\CustomFields\FieldSet;
use Phil\CustomFieldsBundle\Application\FieldValues;
use Phil\CustomFieldsBundle\Application\Schemas;
use Phil\CustomFieldsBundle\Application\ShownValue;
use Twig\Attribute\AsTwigFunction;
use Twig\Error\RuntimeError;

/**
 * Custom fields in templates: the field set of a record, and the values a person sees of it.
 *
 * ```twig
 * {% set fields = custom_field_set('course', [course.category]) %}
 * {{ include('@PhilCustomFields/values.html.twig', {values: custom_field_values(fields, course.fields)}) }}
 * ```
 */
final readonly class CustomFieldsExtension
{
    public function __construct(
        private Schemas $schemas,
        private FieldValues $values,
    ) {
    }

    /**
     * @param array<string> $categories the record's category and the categories above it
     * @param array<string> $chosen     the names of the kits chosen for the record
     */
    #[AsTwigFunction('custom_field_set')]
    public function fieldSet(string $schema, array $categories = [], array $chosen = []): FieldSet
    {
        return $this->schemas->get($schema)->fieldSet(array_values($categories), array_values($chosen));
    }

    /**
     * @param array<array-key, mixed> $stored the record's stored values
     *
     * @return list<ShownValue>
     *
     * @throws RuntimeError when the audience is neither "public" nor "staff"
     */
    #[AsTwigFunction('custom_field_values')]
    public function values(FieldSet $fieldSet, array $stored, string $audience = 'public'): array
    {
        $for = Audience::tryFrom($audience) ?? throw new RuntimeError(\sprintf('The audience is "public" or "staff", not "%s".', $audience));

        return $this->values->shown($fieldSet, $stored, $for);
    }
}
