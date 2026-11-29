<?php

declare(strict_types=1);

namespace Phil\CustomFieldsBundle\Tests\Benchmark;

use Phil\CustomFields\Audience;
use Phil\CustomFields\Field;
use Phil\CustomFields\FieldSet;
use Phil\CustomFields\FieldType;
use Phil\CustomFields\Validator;
use Phil\CustomFields\Visibility;
use Phil\CustomFieldsBundle\Application\Exposures;
use Phil\CustomFieldsBundle\Application\FieldValues;
use Phil\CustomFieldsBundle\Tests\Fixtures\Courses;

/**
 * The hot path of a record's page: the values a member sees of a hundred custom fields — a fifth internal, twenty
 * formulas — read back from their stored values, and the same values read back after the definition refused one of them.
 */
final readonly class ShownValuesBench
{
    private FieldValues $values;

    private FieldSet $fieldSet;

    /** @var array<string, int|string> */
    private array $stored;

    /** @var array<string, int|string> */
    private array $stale;

    public function __construct()
    {
        $fields = [];
        $stored = [];

        for ($i = 0; $i < 80; ++$i) {
            $internal = 0 === $i % 5;
            $fields[] = new Field('n'.$i, FieldType::Integer, 'Number '.$i, visibility: $internal ? Visibility::Internal : Visibility::Public);
            $stored['n'.$i] = $i;
        }

        for ($i = 0; $i < 20; ++$i) {
            $fields[] = new Field('f'.$i, FieldType::Formula, 'Formula '.$i, scale: 0, formula: \sprintf('n%d * 2 + n%d', 5 * ($i % 16) + 1, 5 * ($i % 16) + 2));
        }

        $this->fieldSet = new FieldSet($fields);
        $this->values = new FieldValues(new Validator(), new Exposures(Courses::permissions()));
        $this->stored = $stored;
        $this->stale = ['n3' => 'three'] + $stored;
    }

    public function benchAHundredFields(): int
    {
        return \count($this->values->shown($this->fieldSet, $this->stored, Audience::Public));
    }

    public function benchAHundredFieldsWithARefusedValue(): int
    {
        return \count($this->values->shown($this->fieldSet, $this->stale, Audience::Public));
    }
}
