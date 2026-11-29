<?php

declare(strict_types=1);

namespace Phil\CustomFields\Tests\Benchmark;

use Phil\CustomFields\Field;
use Phil\CustomFields\FieldSet;
use Phil\CustomFields\FieldType;
use Phil\CustomFields\JsonCodec;
use Phil\CustomFields\Record;
use Phil\CustomFields\Relation;
use Phil\CustomFields\Validator;

/**
 * The hot paths of a catalogue or a course list: one record of a hundred fields (texts, numbers, dates, choices and
 * twenty chained formulas) validated, the same record with the aggregates of a thousand related records, and a field
 * set of a hundred fields decoded and built from its stored JSON.
 */
final readonly class CustomFieldsBench
{
    private FieldSet $set;

    /** @var array<string, mixed> */
    private array $input;

    /** @var array<string, list<Record>> */
    private array $related;

    private string $encoded;

    private Validator $validator;

    public function __construct()
    {
        $lines = new FieldSet([new Field('total', FieldType::Decimal, 'Total'), new Field('qty', FieldType::Integer, 'Quantity')]);
        $fields = [];
        $input = [];

        for ($i = 0; $i < 20; ++$i) {
            $fields[] = new Field('text'.$i, FieldType::Text, 'Text', max: 120);
            $fields[] = new Field('number'.$i, FieldType::Decimal, 'Number', min: 0);
            $fields[] = new Field('date'.$i, FieldType::Date, 'Date');
            $fields[] = new Field('choice'.$i, FieldType::Choice, 'Choice', choices: ['bronze', 'silver', 'gold']);
            $fields[] = new Field('formula'.$i, FieldType::Formula, 'Formula', formula: 0 === $i
                ? 'number0 * 2 + sum(lines.total) / coalesce(count(lines), 1)'
                : \sprintf('if(formula%d > 100, formula%d * 0.9, formula%d + number%d)', $i - 1, $i - 1, $i - 1, $i));
            $input['text'.$i] = 'A short value '.$i;
            $input['number'.$i] = (string) ($i * 3.25);
            $input['date'.$i] = '2026-11-29';
            $input['choice'.$i] = 'silver';
        }

        $this->input = $input;
        $this->set = new FieldSet($fields, [new Relation('lines', $lines)]);
        $this->validator = new Validator();
        $records = [];

        for ($i = 0; $i < 1_000; ++$i) {
            $records[] = $this->validator->validate($lines, ['total' => (string) ($i / 4), 'qty' => $i % 7])->record();
        }

        $this->related = ['lines' => $records];
        $this->encoded = new JsonCodec()->encodeFieldSet($this->set);
    }

    public function benchValidateAHundredFields(): int
    {
        return \count($this->validator->validate($this->set, $this->input)->record()->stored());
    }

    public function benchValidateWithAThousandRelatedRecords(): int
    {
        return \count($this->validator->validate($this->set, $this->input, $this->related)->record()->stored());
    }

    public function benchDecodeAHundredFields(): int
    {
        return \count(new JsonCodec()->decodeFieldSet($this->encoded)->fields);
    }
}
