<?php

declare(strict_types=1);

namespace Phil\DirectoryBundle\Infrastructure\CustomFields;

use Override;
use Phil\CustomFields\Field;
use Phil\CustomFields\Violation;
use Phil\CustomFields\Visibility;
use Phil\CustomFieldsBundle\Application\FieldValues;
use Phil\CustomFieldsBundle\Application\Schemas;
use Phil\DirectoryBundle\Application\Contract\GenreFields;
use Phil\DirectoryBundle\Domain\Exception\ListingRefused;

/**
 * `GenreFields` on the schemas of phil/custom-fields-bundle.
 */
final readonly class CustomGenreFields implements GenreFields
{
    public function __construct(
        private Schemas $schemas,
        private FieldValues $values,
    ) {
    }

    #[Override]
    public function stored(string $schema, array $values, array $before = []): array
    {
        $fieldSet = $this->schemas->get($schema)->fieldSet();

        // The versions of a listing keep its values in clear.
        if (array_any($fieldSet->fields, static fn (Field $field): bool => Visibility::Secret === $field->visibility)) {
            throw ListingRefused::because(\sprintf('The schema "%s" has a secret field, which a listing does not keep.', $schema));
        }

        $validation = $this->values->validate($fieldSet, $values, stored: $before);

        if (!$validation->isValid()) {
            throw ListingRefused::because(\sprintf('The fields of the listing are refused: %s.', implode(', ', array_map(static fn (Violation $violation): string => $violation->field.' ('.$violation->code->value.')', $validation->violations))));
        }

        return $validation->record()->stored();
    }

    #[Override]
    public function shown(string $schema, array $stored): array
    {
        return $this->values->shown($this->schemas->get($schema)->fieldSet(), $stored);
    }
}
