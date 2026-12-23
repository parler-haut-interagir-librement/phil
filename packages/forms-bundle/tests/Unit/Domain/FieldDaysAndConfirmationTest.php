<?php

declare(strict_types=1);

namespace Phil\FormsBundle\Tests\Unit\Domain;

use DateTimeImmutable;
use Phil\FormsBundle\Domain\Exception\InvalidEntry;
use Phil\FormsBundle\Domain\Exception\InvalidForm;
use Phil\FormsBundle\Domain\Field\FieldType;
use Phil\FormsBundle\Domain\Model\Form;
use Phil\FormsBundle\Domain\ValueObject\Field;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * A field required from a day, asked no more from another, and one typed twice.
 */
#[CoversClass(Field::class)]
#[CoversClass(Form::class)]
final class FieldDaysAndConfirmationTest extends TestCase
{
    public function testAFieldIsRequiredFromItsDayOn(): void
    {
        $field = Field::of('bio', 'Biographie', FieldType::Textarea, requiredFrom: '2027-03-01');

        self::assertSame(
            [false, false, true, true],
            [$field->isRequiredOn(null), $field->isRequiredOn(new DateTimeImmutable('2027-02-28 23:59:59')), $field->isRequiredOn(new DateTimeImmutable('2027-03-01 00:00')), $field->isRequiredOn(new DateTimeImmutable('2027-12-31'))],
        );
        self::assertNull($field->accept('', new DateTimeImmutable('2027-02-28'))['error']);
        self::assertSame('required', $field->accept('', new DateTimeImmutable('2027-03-01'))['error']);
        self::assertTrue(Field::of('name', 'Nom', FieldType::Text, true)->isRequiredOn(null));

        $consent = Field::of('photo', 'Photo', FieldType::Checkbox, requiredFrom: '2027-03-01');
        self::assertNull($consent->accept(false, new DateTimeImmutable('2027-02-28'))['error']);
        self::assertSame('required', $consent->accept(false, new DateTimeImmutable('2027-03-01'))['error']);
        self::assertNull($consent->accept(true, new DateTimeImmutable('2027-03-01'))['error']);
    }

    public function testTheDayIsReadInTheTimeZoneOfTheMoment(): void
    {
        $field = Field::of('bio', 'Biographie', FieldType::Textarea, requiredFrom: '2027-03-01');

        self::assertTrue($field->isRequiredOn(new DateTimeImmutable('2027-03-01 03:00 UTC')));
        self::assertFalse($field->isRequiredOn(new DateTimeImmutable('2027-02-28 22:00 America/Toronto')), 'the same moment, still the day before in Toronto');
    }

    public function testAFrozenFieldIsAskedNoMoreAndKeepsNoValue(): void
    {
        $form = Form::create('camp', 'Camp', [
            Field::of('name', 'Nom', FieldType::Text, true),
            Field::of('shirt', 'Chandail', FieldType::Choice, true, ['P', 'G'], frozenFrom: '2027-06-01'),
            Field::of('print', 'Texte', FieldType::Text, true, shownWhen: ['==' => [['var' => 'shirt'], 'G']]),
        ]);
        $before = new DateTimeImmutable('2027-05-31 23:59');
        $frozen = new DateTimeImmutable('2027-06-01');

        self::assertSame(['name' => 'Ada', 'shirt' => 'P'], $form->accept(['name' => 'Ada', 'shirt' => 'P'], $before));
        self::assertSame(['name' => 'Ada'], $form->accept(['name' => 'Ada', 'shirt' => 'G', 'print' => 'x'], $frozen), 'nor the field its condition reads it for');
        self::assertSame(['name', 'shirt', 'print'], $this->names($form->fieldsFor([], $before)));
        self::assertSame(['name', 'print'], $this->names($form->fieldsFor([], $frozen)));
        self::assertSame(['name', 'shirt', 'print'], $this->names($form->fieldsFor([])));

        $this->expectExceptionObject(InvalidEntry::with(['shirt' => 'required']));
        $form->accept(['name' => 'Ada'], $before);
    }

    public function testTheDefinitionIsReadBack(): void
    {
        $field = Field::of('email', 'Courriel', FieldType::Email, requiredFrom: '2027-03-01', frozenFrom: '2027-03-02', confirmation: ' Courriel, de nouveau ');
        $array = $field->toArray();

        self::assertSame(['required_from' => '2027-03-01', 'frozen_from' => '2027-03-02', 'confirmation' => 'Courriel, de nouveau'], \array_slice($array, 6));
        self::assertEquals($field, Field::fromArray($array));
        self::assertCount(6, Field::of('a', 'A', FieldType::Text)->toArray());
    }

    /**
     * @param array<string, mixed> $options
     */
    #[DataProvider('refused')]
    public function testADefinitionAgainstTheRulesIsRefused(array $options, string $message): void
    {
        $this->expectException(InvalidForm::class);
        $this->expectExceptionMessageIsOrContains($message);

        /** @phpstan-ignore argument.type */
        Field::of(...['name' => 'a', 'label' => 'A', 'type' => FieldType::Text, ...$options]);
    }

    /**
     * @return iterable<string, array{array<string, mixed>, string}>
     */
    public static function refused(): iterable
    {
        yield 'required from no date' => [['requiredFrom' => '2027-02-30'], 'The days from which "a" is required and frozen are dates, YYYY-MM-DD; "2027-02-30" is not.'];
        yield 'frozen from no date' => [['frozenFrom' => 'demain'], 'The days from which "a" is required and frozen are dates, YYYY-MM-DD; "demain" is not.'];
        yield 'always and from a day' => [['required' => true, 'requiredFrom' => '2027-03-01'], 'A field always required is not required from a day: "a".'];
        yield 'required the day it is frozen' => [['requiredFrom' => '2027-03-01', 'frozenFrom' => '2027-03-01'], '"a" is required before the day it is frozen: 2027-03-01 is not before 2027-03-01.'];
        yield 'a choice typed twice' => [['type' => FieldType::Choice, 'choices' => ['x'], 'confirmation' => 'B'], 'Only a field of one line of text is typed again to be confirmed: "a".'];
        yield 'an empty label' => [['confirmation' => '  '], 'The label of the confirmation of "a" is 1 to 255 characters.'];
        yield 'a label too long' => [['confirmation' => str_repeat('é', 256)], 'The label of the confirmation of "a" is 1 to 255 characters.'];
    }

    public function testAConfirmationTakesALabelOf255CharactersOnAnyLineOfText(): void
    {
        foreach ([FieldType::Text, FieldType::Email, FieldType::Url] as $type) {
            self::assertSame(str_repeat('é', 255), Field::of('a', 'A', $type, confirmation: str_repeat('é', 255))->confirmation);
        }
    }

    /**
     * @param list<Field> $fields
     *
     * @return list<string>
     */
    private function names(array $fields): array
    {
        return array_map(static fn (Field $field): string => $field->name, $fields);
    }
}
