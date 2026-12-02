<?php

declare(strict_types=1);

namespace Phil\ProfilesBundle\Tests\Unit\Domain;

use Phil\ProfilesBundle\Domain\Enum\Audience;
use Phil\ProfilesBundle\Domain\Enum\FieldType;
use Phil\ProfilesBundle\Domain\Exception\InvalidProfile;
use Phil\ProfilesBundle\Domain\ValueObject\FieldDefinition;
use Phil\ProfilesBundle\Domain\ValueObject\FieldDefinitions;
use Phil\ProfilesBundle\Tests\Unit\Fixture\AssertsThrown;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(FieldDefinition::class)]
#[CoversClass(FieldDefinitions::class)]
final class FieldDefinitionTest extends TestCase
{
    use AssertsThrown;

    public function testTheDefaults(): void
    {
        $field = new FieldDefinition('city');

        self::assertSame('city', $field->name);
        self::assertSame(FieldType::Line, $field->type);
        self::assertSame(120, $field->maxLength);
        self::assertSame([], $field->choices);
        self::assertFalse($field->filterable);
        self::assertSame(Audience::Members, $field->defaultAudience);
    }

    public function testAName(): void
    {
        self::assertThrown(InvalidProfile::class, 'A field name', static fn (): FieldDefinition => new FieldDefinition('City'));
    }

    public function testTheBounds(): void
    {
        self::assertSame(255, new FieldDefinition('a', FieldType::Line, 255)->maxLength);
        self::assertSame(1, new FieldDefinition('a', FieldType::Line, 1)->maxLength);
        self::assertSame(5000, new FieldDefinition('a', FieldType::Text, 5000)->maxLength);
        self::assertThrown(InvalidProfile::class, 'The field "a" holds 1 to 255 characters at most.', static fn (): FieldDefinition => new FieldDefinition('a', FieldType::Line, 256));
        self::assertThrown(InvalidProfile::class, 'The field "a" holds 1 to 255 characters at most.', static fn (): FieldDefinition => new FieldDefinition('a', FieldType::Url, 256));
        self::assertThrown(InvalidProfile::class, 'The field "a" holds 1 to 5000 characters at most.', static fn (): FieldDefinition => new FieldDefinition('a', FieldType::Text, 5001));
        self::assertThrown(InvalidProfile::class, 'holds 1 to', static fn (): FieldDefinition => new FieldDefinition('a', FieldType::Line, 0));
    }

    public function testOnlyALineOrAChoiceIsFilterable(): void
    {
        self::assertTrue(new FieldDefinition('a', FieldType::Line, filterable: true)->filterable);
        self::assertTrue(new FieldDefinition('a', FieldType::Choice, choices: ['x'], filterable: true)->filterable);
        self::assertThrown(InvalidProfile::class, 'The field "a" is a text: the directory filters on a line or a choice only.', static fn (): FieldDefinition => new FieldDefinition('a', FieldType::Text, filterable: true));
        self::assertThrown(InvalidProfile::class, 'is a url', static fn (): FieldDefinition => new FieldDefinition('a', FieldType::Url, filterable: true));
    }

    public function testTheChoices(): void
    {
        self::assertSame(['x', 'y'], new FieldDefinition('a', FieldType::Choice, choices: ['x', 'x', 'y'])->choices);
        self::assertCount(100, new FieldDefinition('a', FieldType::Choice, choices: array_map(static fn (int $i): string => 'c'.$i, range(1, 100)))->choices);
        self::assertThrown(InvalidProfile::class, 'The choice "a" lists 1 to 100 values.', static fn (): FieldDefinition => new FieldDefinition('a', FieldType::Choice));
        self::assertThrown(InvalidProfile::class, 'lists 1 to 100', static fn (): FieldDefinition => new FieldDefinition('a', FieldType::Choice, choices: array_map(static fn (int $i): string => 'c'.$i, range(1, 101))));
        self::assertThrown(InvalidProfile::class, 'A field name', static fn (): FieldDefinition => new FieldDefinition('a', FieldType::Choice, choices: ['X']));
        self::assertThrown(InvalidProfile::class, 'Only a choice lists values; the field "a" is a line.', static fn (): FieldDefinition => new FieldDefinition('a', choices: ['x']));
    }

    public function testALineValue(): void
    {
        $field = new FieldDefinition('city', FieldType::Line, 6);

        self::assertSame('Québec', $field->normalize(' Québec '));
        self::assertThrown(InvalidProfile::class, 'A value of "city" is 1 to 6 characters', static fn (): string => $field->normalize('Montréal'));
    }

    public function testATextValue(): void
    {
        $field = new FieldDefinition('about', FieldType::Text, 7);

        self::assertSame("one\ntwo", $field->normalize("one\r\ntwo"));
        self::assertThrown(InvalidProfile::class, 'A value of "about" is 1 to 7 bytes', static fn (): string => $field->normalize('one two three'));
    }

    public function testAnAddressValue(): void
    {
        $field = new FieldDefinition('website', FieldType::Url);

        self::assertSame('https://example.org/', $field->normalize(' HTTPS://Example.org '));
        self::assertThrown(InvalidProfile::class, 'The field "website" is a web address, http or https, on a public host.', static fn (): string => $field->normalize('javascript:alert(1)'));
        self::assertThrown(InvalidProfile::class, 'on a public host', static fn (): string => $field->normalize('http://127.0.0.1/'));
        self::assertSame('https://example.org/'.str_repeat('a', 235), $field->normalize('https://example.org/'.str_repeat('a', 235)));
        self::assertThrown(InvalidProfile::class, 'The field "website" is an address of 255 characters at most.', static fn (): string => $field->normalize('https://example.org/'.str_repeat('a', 236)));
    }

    public function testAChoiceValue(): void
    {
        $field = new FieldDefinition('level', FieldType::Choice, choices: ['beginner', 'expert']);

        self::assertSame('expert', $field->normalize('expert'));
        self::assertThrown(InvalidProfile::class, 'The field "level" is one of its 2 values.', static fn (): string => $field->normalize('Expert'));
    }

    public function testTheDefinitions(): void
    {
        $city = new FieldDefinition('city');
        $level = new FieldDefinition('level', FieldType::Choice, choices: ['x']);
        $fields = new FieldDefinitions([$level, $city]);

        self::assertSame(['level' => $level, 'city' => $city], $fields->all());
        self::assertSame($city, $fields->get('city'));
        self::assertTrue($fields->has('city'));
        self::assertFalse($fields->has('town'));
        self::assertSame([], new FieldDefinitions()->all());
        self::assertThrown(InvalidProfile::class, 'The application declares no field "town".', static fn (): FieldDefinition => $fields->get('town'));
        self::assertThrown(InvalidProfile::class, 'declares no field "x'.str_repeat('é', 79).'".', static fn (): FieldDefinition => $fields->get('x'.str_repeat('é', 100)));
        self::assertThrown(InvalidProfile::class, 'no field "'.str_repeat('t', 80).'"', static fn (): FieldDefinition => $fields->get(str_repeat('t', 90)));
        self::assertThrown(InvalidProfile::class, 'The field "city" is declared twice.', static fn (): FieldDefinitions => new FieldDefinitions([$city, $city]));
    }

    public function testFiftyDefinitionsAtMost(): void
    {
        $fields = array_map(static fn (int $i): FieldDefinition => new FieldDefinition('f'.$i), range(1, 50));

        self::assertCount(50, new FieldDefinitions($fields)->all());
        self::assertThrown(InvalidProfile::class, 'An application declares 50 fields at most.', static fn (): FieldDefinitions => new FieldDefinitions([...$fields, new FieldDefinition('f51')]));
    }
}
