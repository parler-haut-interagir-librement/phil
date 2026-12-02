<?php

declare(strict_types=1);

namespace Phil\GlossaryBundle\Tests\Unit\Domain;

use Phil\GlossaryBundle\Domain\Exception\InvalidTerm;
use Phil\GlossaryBundle\Domain\ValueObject\GlossaryEntry;
use Phil\GlossaryBundle\Domain\ValueObject\Spelling;
use Phil\GlossaryBundle\Tests\Unit\Fixture\AssertsThrown;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(GlossaryEntry::class)]
final class GlossaryEntryTest extends TestCase
{
    use AssertsThrown;

    public function testAnEntryWithItsDefaults(): void
    {
        $entry = GlossaryEntry::create(null, ' Société ', "  A company.\n", locale: 'fr');

        self::assertSame('societe', $entry->slug->value);
        self::assertSame('Société', $entry->label->text);
        self::assertSame('A company.', $entry->definition);
        self::assertSame([], $entry->forms);
        self::assertSame([], $entry->discouraged);
        self::assertNull($entry->expansion);
        self::assertFalse($entry->caseSensitive);
        self::assertTrue($entry->autoLink);
        self::assertEquals([Spelling::of('Société')], $entry->linkedSpellings());
    }

    public function testAnEntryWithEverything(): void
    {
        $entry = GlossaryEntry::create('isbn', 'ISBN', 'An identifier.', ['ISBNs', 'isbn number'], ['Isbn'], 'International Standard Book Number', true, false);

        self::assertSame('isbn', $entry->slug->value);
        self::assertSame(['ISBNs', 'isbn number'], array_map(static fn (Spelling $form): string => $form->text, $entry->forms));
        self::assertSame(['Isbn'], array_map(static fn (Spelling $form): string => $form->text, $entry->discouraged));
        self::assertSame('International Standard Book Number', $entry->expansion?->text);
        self::assertTrue($entry->caseSensitive);
        self::assertFalse($entry->autoLink);
        self::assertSame(['ISBN', 'ISBNs', 'isbn number'], array_map(static fn (Spelling $form): string => $form->text, $entry->linkedSpellings()));
    }

    public function testRepeatedSpellingsAreKeptOnce(): void
    {
        $entry = GlossaryEntry::create(null, 'Book', 'Pages.', ['books', 'Books', 'book', 'BOOKS '], ['Bok', 'Bok']);

        self::assertSame(['books'], array_map(static fn (Spelling $form): string => $form->text, $entry->forms));
        self::assertSame(['Bok'], array_map(static fn (Spelling $form): string => $form->text, $entry->discouraged));
    }

    public function testSpellingsDifferingInCaseAreKeptWhenTheCaseCounts(): void
    {
        $entry = GlossaryEntry::create(null, 'Nasa', 'Agency.', ['NASA', 'Nasa'], caseSensitive: true);

        self::assertSame(['NASA'], array_map(static fn (Spelling $form): string => $form->text, $entry->forms));
    }

    public function testABlankExpansionIsNone(): void
    {
        self::assertNull(GlossaryEntry::create(null, 'Book', 'Pages.', expansion: '  ')->expansion);
        self::assertNull(GlossaryEntry::create(null, 'Book', 'Pages.', expansion: '')->expansion);
    }

    public function testASpellingToCorrectThatLinksIsRefused(): void
    {
        self::assertThrown(InvalidTerm::class, '"books" is both a spelling of "Book" and a spelling to correct.', static fn (): mixed => GlossaryEntry::create(null, 'Book', 'Pages.', ['books'], ['books']));
    }

    public function testTheLabelCannotBeCorrected(): void
    {
        $this->expectException(InvalidTerm::class);
        GlossaryEntry::create(null, 'Book', 'Pages.', discouraged: ['Book']);
    }

    public function testASpellingToCorrectMayDifferInCaseFromOneThatLinks(): void
    {
        $entry = GlossaryEntry::create(null, 'BAnQ', 'Library.', discouraged: ['BANQ']);

        self::assertSame('BANQ', $entry->discouraged[0]->text);
    }

    public function testAnEmptyDefinitionIsRefused(): void
    {
        self::assertThrown(InvalidTerm::class, 'The definition of "Book" is valid UTF-8 of 1 to 10000 characters.', static fn (): mixed => GlossaryEntry::create(null, 'Book', " \n "));
    }

    public function testTheLongestDefinition(): void
    {
        self::assertSame(10_000, mb_strlen(GlossaryEntry::create(null, 'Book', str_repeat('é', 10_000))->definition));

        $this->expectException(InvalidTerm::class);
        GlossaryEntry::create(null, 'Book', str_repeat('é', 10_001));
    }

    public function testADefinitionThatIsNotUtf8IsRefused(): void
    {
        $this->expectException(InvalidTerm::class);
        GlossaryEntry::create(null, 'Book', "Pa\xFFges.");
    }

    public function testFiftySpellingsOfAKindAtMost(): void
    {
        $forms = array_map(static fn (int $i): string => 'form '.$i, range(1, 50));
        self::assertCount(50, GlossaryEntry::create(null, 'Book', 'Pages.', $forms, array_map(static fn (string $form): string => 'x'.$form, $forms))->discouraged);

        self::assertThrown(InvalidTerm::class, '"Book" has more than 50 spellings of one kind.', static fn (): mixed => GlossaryEntry::create(null, 'Book', 'Pages.', [...$forms, 'one more']));
    }

    public function testTooManySpellingsToCorrectAreRefused(): void
    {
        $this->expectException(InvalidTerm::class);
        GlossaryEntry::create(null, 'Book', 'Pages.', discouraged: array_map(static fn (int $i): string => 'bok '.$i, range(1, 51)));
    }

    public function testASpellingIsChecked(): void
    {
        $this->expectException(InvalidTerm::class);
        GlossaryEntry::create(null, 'Book', 'Pages.', ["bo\x07ok"]);
    }
}
