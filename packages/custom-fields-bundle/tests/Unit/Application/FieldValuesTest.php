<?php

declare(strict_types=1);

namespace Phil\CustomFieldsBundle\Tests\Unit\Application;

use Phil\CustomFields\Audience;
use Phil\CustomFields\Condition;
use Phil\CustomFields\Field;
use Phil\CustomFields\FieldSet;
use Phil\CustomFields\FieldType;
use Phil\CustomFields\Relation;
use Phil\CustomFields\Validator;
use Phil\CustomFields\Violation;
use Phil\CustomFields\ViolationCode;
use Phil\CustomFields\Visibility;
use Phil\CustomFieldsBundle\Application\Exposures;
use Phil\CustomFieldsBundle\Application\FieldValues;
use Phil\CustomFieldsBundle\Application\ShownValue;
use Phil\CustomFieldsBundle\Tests\Fixtures\Courses;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(FieldValues::class)]
#[CoversClass(ShownValue::class)]
final class FieldValuesTest extends TestCase
{
    public function testEnteredValuesAreChecked(): void
    {
        $validation = $this->values()->validate(Courses::fieldSet(), ['hours' => '7.25', 'code' => 'A1']);

        self::assertSame(['hours'], array_map(static fn (Violation $violation): string => $violation->field, $validation->violations));
        self::assertSame(ViolationCode::TooPrecise, $validation->violations[0]->code);
        self::assertTrue($this->values()->validate(Courses::fieldSet(), ['hours' => '7.5', 'code' => 'A1'])->isValid());
    }

    public function testRelatedRecordsReachTheValidator(): void
    {
        $lessons = new FieldSet([new Field('minutes', FieldType::Integer, 'Minutes')]);
        $fieldSet = new FieldSet([new Field('total', FieldType::Formula, 'Total', scale: 0, formula: 'sum(lessons.minutes)')], [new Relation('lessons', $lessons)]);
        $validator = new Validator();
        $related = ['lessons' => [$validator->validate($lessons, ['minutes' => 30])->record(), $validator->validate($lessons, ['minutes' => 45])->record()]];

        self::assertEquals(75, $this->values()->validate($fieldSet, [], $related)->record()->get('total'));
        self::assertEquals(75, $this->values()->read($fieldSet, [], $related)['total']);
    }

    public function testStoredValuesAreReadBackWithTheirFormulas(): void
    {
        $values = $this->values()->read(Courses::fieldSet(), ['hours' => '7.5', 'code' => 'A1', 'rate' => '80.00', 'topics' => ['Law']]);

        self::assertSame(['hours', 'level', 'summary', 'code', 'seats', 'online', 'starts', 'topics', 'rate', 'cost', 'grade_note'], array_keys($values));
        self::assertSame(['7.5', 'Beginner', 'A1', ['Law'], '80.00'], [$values['hours'], $values['level'], $values['code'], $values['topics'], $values['rate']]);
        self::assertEqualsWithDelta(600.0, $values['cost'], 0.001);
        self::assertNull($values['seats']);
    }

    public function testRefusedAndUnknownValuesAreLeftOut(): void
    {
        $values = $this->values()->read(Courses::fieldSet(), ['hours' => '7.5', 'code' => 'A1', 'rate' => '80', 'level' => 'Expert', 'gone' => 'x', 'cost' => 3, 7 => 'y']);

        self::assertSame('Beginner', $values['level']);
        self::assertArrayNotHasKey('gone', $values);
        self::assertEqualsWithDelta(600.0, $values['cost'], 0.001);
    }

    public function testAMissingRequiredValueLeavesTheFormulasEmpty(): void
    {
        $values = $this->values()->read(Courses::fieldSet(), ['code' => 'A1', 'rate' => '80', 'seats' => '12', 'online' => '1', 'level' => 'Expert']);

        self::assertNull($values['hours']);
        self::assertNull($values['cost']);
        self::assertNull($values['level']);
        self::assertSame(['A1', '80.00', 12, true], [$values['code'], $values['rate'], $values['seats'], $values['online']]);
    }

    public function testASecretBetweenTwoValuesLeavesTheOthersWhenARequiredOneIsMissing(): void
    {
        $fieldSet = new FieldSet([
            new Field('code', FieldType::Text, 'Code', visibility: Visibility::Secret),
            new Field('title', FieldType::Text, 'Title', required: true),
            new Field('note', FieldType::Text, 'Note'),
        ]);

        self::assertSame(['title' => null, 'note' => 'Read'], $this->values()->read($fieldSet, ['code' => '1234', 'note' => 'Read']));
    }

    public function testSecretsAreNeverReadBack(): void
    {
        self::assertSame(['title' => 'Safety'], $this->values()->read(Courses::withSecret(), ['title' => 'Safety', 'access_code' => '1234']));
        self::assertSame(['title' => 'Safety'], $this->values()->read(Courses::withSecret(), ['title' => 'Safety']));
    }

    public function testThePublicSeesThePublicValuesThatAreNotEmpty(): void
    {
        $shown = $this->values()->shown(Courses::fieldSet(), ['hours' => '7.5', 'code' => 'A1', 'rate' => '80', 'summary' => '', 'online' => false, 'topics' => [], 'grade_note' => 'Strict']);

        self::assertSame(['hours' => '7.5', 'level' => 'Beginner', 'code' => 'A1', 'online' => false], $this->byKey($shown));
    }

    public function testTheStaffSeesTheInternalValues(): void
    {
        $shown = $this->values(['ROLE_ADMIN', 'ROLE_GRADER'])->shown(Courses::fieldSet(), ['hours' => '7.5', 'code' => 'A1', 'rate' => '80', 'grade_note' => 'Strict'], Audience::Staff);

        self::assertSame(['hours', 'level', 'code', 'rate', 'cost', 'grade_note'], array_keys($this->byKey($shown)));
        self::assertSame('Hourly cost', $shown[3]->field->label);
    }

    public function testTheStaffAudienceWithoutTheStaffPermissionIsThePublicOne(): void
    {
        $shown = $this->values()->shown(Courses::fieldSet(), ['hours' => '7.5', 'code' => 'A1', 'rate' => '80'], Audience::Staff);

        self::assertSame(['hours', 'level', 'code'], array_keys($this->byKey($shown)));
    }

    public function testAFieldItsConditionHidesIsNotShown(): void
    {
        $values = $this->values();
        $stored = ['diet' => 'none', 'allergy' => 'nuts'];

        self::assertSame(['diet' => 'none', 'allergy' => null, 'name' => null, 'length' => null], $values->read($this->guest(), $stored));
        self::assertSame(['diet' => 'none'], $this->byKey($values->shown($this->guest(), $stored)));
        self::assertSame(['diet' => 'allergy', 'allergy' => 'nuts', 'name' => null, 'length' => null], $values->read($this->guest(), ['diet' => 'allergy', 'allergy' => 'nuts', 'length' => 4]));
        self::assertSame(['diet' => null, 'allergy' => null, 'name' => 'Zoé', 'length' => 1], $values->read($this->guest(), ['diet' => 'other', 'name' => 'Zoé', 'allergy' => 'nuts']));
        self::assertSame(['diet' => 'none', 'allergy' => 'nuts', 'name' => 'Zoé'], $values->validate($this->guest(), ['diet' => 'none', 'name' => 'Zoé'], [], $stored)->record()->stored());
    }

    public function testARefusedValueRevealedByADefaultIsLeftOutToo(): void
    {
        $set = new FieldSet([
            new Field('kind', FieldType::Choice, 'Kind', default: 'a', choices: ['a', 'b']),
            new Field('seats', FieldType::Integer, 'Seats', shownWhen: new Condition('kind', 'a')),
        ]);

        self::assertSame(['kind' => 'a', 'seats' => null], $this->values()->read($set, ['kind' => 'removed', 'seats' => 'many']));
    }

    private function guest(): FieldSet
    {
        return new FieldSet([
            new Field('diet', FieldType::Choice, 'Diet', choices: ['none', 'allergy']),
            new Field('allergy', FieldType::Text, 'Allergy', required: true, shownWhen: new Condition('diet', 'allergy')),
            new Field('name', FieldType::Text, 'Name', required: true),
            new Field('length', FieldType::Formula, 'Length', scale: 0, formula: '1'),
        ]);
    }

    /**
     * @param list<string> $granted
     */
    private function values(array $granted = []): FieldValues
    {
        return new FieldValues(new Validator(), new Exposures(Courses::permissions($granted)));
    }

    /**
     * @param list<ShownValue> $shown
     *
     * @return array<string, mixed>
     */
    private function byKey(array $shown): array
    {
        $values = [];

        foreach ($shown as $value) {
            $values[$value->field->key] = $value->value;
        }

        return $values;
    }
}
