<?php

declare(strict_types=1);

namespace Phil\CustomFields\Tests\Unit;

use Phil\CustomFields\Exception\InvalidInput;
use Phil\CustomFields\Field;
use Phil\CustomFields\FieldSet;
use Phil\CustomFields\FieldType;
use Phil\CustomFields\Record;
use Phil\CustomFields\Validator;
use Phil\CustomFields\Visibility;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(Record::class)]
final class RecordTest extends TestCase
{
    private FieldSet $set;

    protected function setUp(): void
    {
        $this->set = new FieldSet([
            new Field('name', FieldType::Text, 'Name'),
            new Field('price', FieldType::Decimal, 'Price'),
            new Field('seats', FieldType::Integer, 'Seats'),
            new Field('open', FieldType::Boolean, 'Open'),
            new Field('tags', FieldType::MultiChoice, 'Tags', choices: ['a', 'b']),
            new Field('note', FieldType::Text, 'Note'),
            new Field('code', FieldType::Text, 'Code', visibility: Visibility::Secret),
            new Field('pin', FieldType::Integer, 'Pin', visibility: Visibility::Secret),
            new Field('key', FieldType::Text, 'Key', visibility: Visibility::Secret),
            new Field('total', FieldType::Formula, 'Total', formula: 'price * seats'),
            new Field('empty', FieldType::Formula, 'Empty', formula: 'null'),
            new Field('closed', FieldType::Boolean, 'Closed'),
        ]);
    }

    public function testItKeepsSecretsApart(): void
    {
        $record = $this->record();

        self::assertSame($this->set, $record->fieldSet);
        self::assertSame(['name' => 'Ada', 'price' => '2.50', 'seats' => 4, 'open' => false, 'tags' => ['b']], $record->stored());
        self::assertSame(['code' => 'xyz', 'pin' => 1234], $record->secrets());
        self::assertSame('xyz', $record->secret('code'));
        self::assertNull($record->secret('key'));
        self::assertSame(10.0, $record->get('total'));
        self::assertNull($record->get('note'));
    }

    public function testWhatFormulasRead(): void
    {
        self::assertSame(['price' => 2.5, 'seats' => 4, 'open' => false, 'total' => 10.0, 'empty' => null, 'closed' => null], $this->record()->forFormulas());
    }

    public function testASecretIsNotReadAsAValue(): void
    {
        $this->expectException(InvalidInput::class);
        $this->expectExceptionMessageIs('The field "code" is secret: read it through secret().');
        $this->record()->get('code');
    }

    public function testAValueIsNotReadAsASecret(): void
    {
        $this->expectException(InvalidInput::class);
        $this->expectExceptionMessageIs('The field "name" is not secret: read it through get().');
        $this->record()->secret('name');
    }

    public function testAnUnknownFieldIsRefused(): void
    {
        $this->expectException(InvalidInput::class);
        $this->record()->get('missing');
    }

    public function testAStoredRecordReadsBack(): void
    {
        $record = $this->record();
        $again = new Validator()->validate($this->set, $record->stored() + $record->secrets())->record();

        self::assertEquals($record, $again);
    }

    private function record(): Record
    {
        return new Validator()->validate($this->set, [
            'name' => 'Ada',
            'price' => '2.5',
            'seats' => '4',
            'open' => '0',
            'tags' => ['b'],
            'code' => 'xyz',
            'pin' => 1234,
        ])->record();
    }
}
