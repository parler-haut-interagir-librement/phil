<?php

declare(strict_types=1);

namespace Phil\CommerceCatalogBundle\Infrastructure\CustomFields;

use Override;
use Phil\CommerceCatalogBundle\Application\Contract\ProductTypes;
use Phil\CommerceCatalogBundle\Domain\Exception\CatalogRefused;
use Phil\CustomFields\Exception\InvalidInput;
use Phil\CustomFields\FieldType;
use Phil\CustomFields\Validator;
use Phil\CustomFieldsBundle\Application\Schemas;

/**
 * The product types as kits of one schema of `phil/custom-fields-bundle`, `product` by default: a type is the name of a
 * kit, and a product of that type has the schema's own fields and the kit's. Each attribute is checked as the text a
 * form would send; a multiple choice holds its choices separated by commas. A formula is computed, never an attribute.
 */
final readonly class CustomFieldsProductTypes implements ProductTypes
{
    public const string DEFAULT_SCHEMA = 'product';

    public function __construct(
        private Schemas $schemas,
        private Validator $validator,
        private string $schema = self::DEFAULT_SCHEMA,
    ) {
    }

    #[Override]
    public function problemsOf(string $type, array $attributes): array
    {
        $schema = $this->schemas->get($this->schema);

        try {
            $schema->kits->kit($type);
        } catch (InvalidInput $invalidInput) {
            throw CatalogRefused::unknownType($type, $invalidInput);
        }

        $fieldSet = $schema->fieldSet(chosen: [$type]);
        $input = [];

        foreach ($fieldSet->fields as $key => $field) {
            if (FieldType::Formula === $field->type || !isset($attributes[$key])) {
                continue;
            }

            $input[$key] = FieldType::MultiChoice === $field->type ? array_map(trim(...), explode(',', $attributes[$key])) : $attributes[$key];
        }

        $problems = [];

        foreach ($this->validator->validate($fieldSet, $input)->violations as $violation) {
            $problems[$violation->field] = $violation->code->value;
        }

        ksort($problems, \SORT_STRING);

        return $problems;
    }
}
