<?php

declare(strict_types=1);

namespace Phil\AccessibilityInfoBundle\Tests\Unit\Domain;

use Phil\AccessibilityInfo\Feature;
use Phil\AccessibilityInfoBundle\Domain\Exception\InvalidAccessNeeds;
use Phil\AccessibilityInfoBundle\Domain\ValueObject\AccessNeeds;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(AccessNeeds::class)]
#[CoversClass(InvalidAccessNeeds::class)]
final class AccessNeedsTest extends TestCase
{
    public function testTheFeaturesAreKeptOnceInTheOrderOfTheirCases(): void
    {
        $needs = AccessNeeds::of([Feature::QuietRoom, Feature::StepFreeRoute, Feature::QuietRoom], true, "  Front row.\nNear an exit.  ");

        self::assertSame([Feature::StepFreeRoute, Feature::QuietRoom], $needs->features);
        self::assertTrue($needs->supportPerson);
        self::assertSame("Front row.\nNear an exit.", $needs->note);
        self::assertTrue($needs->needs(Feature::QuietRoom));
        self::assertFalse($needs->needs(Feature::Braille));
        self::assertFalse($needs->isEmpty());
    }

    public function testNothingDeclaredIsEmpty(): void
    {
        $needs = AccessNeeds::of([], note: '   ');

        self::assertSame([], $needs->features);
        self::assertFalse($needs->supportPerson);
        self::assertNull($needs->note);
        self::assertTrue($needs->isEmpty());
        self::assertTrue(AccessNeeds::of([])->isEmpty());
    }

    public function testEachPartAloneIsANeed(): void
    {
        self::assertFalse(AccessNeeds::of([Feature::Braille])->isEmpty());
        self::assertFalse(AccessNeeds::of([], true)->isEmpty());
        self::assertFalse(AccessNeeds::of([], note: 'A chair')->isEmpty());
    }

    public function testALetterOutsideAsciiIsNoControlCharacter(): void
    {
        // The second byte of "Ā" in UTF-8, 0x80, would be a control character read as Latin-1.
        self::assertSame('Āé ok', AccessNeeds::of([], note: 'Āé ok')->note);
    }

    public function testTheNoteIsAtMostAThousandCharacters(): void
    {
        self::assertSame(1000, mb_strlen((string) AccessNeeds::of([], note: str_repeat('é', 1000))->note));

        $this->expectException(InvalidAccessNeeds::class);
        $this->expectExceptionMessageIsOrContains('The note is longer than 1000 characters.');

        AccessNeeds::of([], note: str_repeat('é', 1001));
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function invalidNotes(): iterable
    {
        yield 'a tab' => ["Front\trow", 'control character'];
        yield 'a carriage return' => ["Front\rrow", 'control character'];
        yield 'a nul byte' => ["Front\0row", 'control character'];
        yield 'not UTF-8' => ["Front \xC3\x28 row", 'The note is not UTF-8.'];
    }

    #[DataProvider('invalidNotes')]
    public function testItRefusesAnInvalidNote(string $note, string $message): void
    {
        $this->expectException(InvalidAccessNeeds::class);
        $this->expectExceptionMessageIsOrContains($message);

        AccessNeeds::of([], note: $note);
    }

    public function testItGoesToAnArrayAndBack(): void
    {
        $needs = AccessNeeds::of([Feature::Captioning, Feature::HearingLoop], true, 'Seat near the screen');

        self::assertSame(['features' => ['hearing-loop', 'captioning'], 'support_person' => true, 'note' => 'Seat near the screen'], $needs->toArray());
        self::assertEquals($needs, AccessNeeds::fromArray($needs->toArray()));
        self::assertEquals(AccessNeeds::of([]), AccessNeeds::fromArray(['note' => null, 'support_person' => false, 'features' => []]));
    }

    /**
     * @return iterable<string, array{mixed, string}>
     */
    public static function invalidArrays(): iterable
    {
        $valid = ['features' => ['braille'], 'support_person' => false, 'note' => null];

        yield 'not a map' => ['braille', 'exactly "features", "support_person" and "note"'];
        yield 'a missing key' => [['features' => [], 'support_person' => false], 'exactly "features", "support_person" and "note"'];
        yield 'another key' => [[...$valid, 'name' => 'Ada'], 'exactly "features", "support_person" and "note"'];
        yield 'features not a list' => [['features' => 'braille'] + $valid, '"features" is a list.'];
        yield 'features a map' => [['features' => ['a' => 'braille']] + $valid, '"features" is a list.'];
        yield 'an unknown feature' => [['features' => ['wings']] + $valid, '"features" holds something other than a feature'];
        yield 'a feature not a string' => [['features' => [1]] + $valid, '"features" holds something other than a feature'];
        yield 'support person not a boolean' => [['support_person' => 1] + $valid, '"support_person" is a boolean.'];
        yield 'note not a string' => [['note' => 12] + $valid, '"note" is a string or null.'];
        yield 'a note too long' => [['note' => str_repeat('a', 1001)] + $valid, 'The note is longer than 1000 characters.'];
    }

    #[DataProvider('invalidArrays')]
    public function testItRefusesAnotherForm(mixed $data, string $message): void
    {
        $this->expectException(InvalidAccessNeeds::class);
        $this->expectExceptionMessageIsOrContains($message);

        AccessNeeds::fromArray($data);
    }
}
