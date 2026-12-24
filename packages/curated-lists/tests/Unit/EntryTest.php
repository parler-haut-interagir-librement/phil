<?php

declare(strict_types=1);

namespace Phil\CuratedLists\Tests\Unit;

use DateTimeImmutable;
use Phil\CuratedLists\Entry;
use Phil\CuratedLists\Exception\InvalidCuratedList;
use Phil\CuratedLists\ItemRef;
use Phil\CuratedLists\Text;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(Entry::class)]
#[CoversClass(Text::class)]
#[CoversClass(InvalidCuratedList::class)]
final class EntryTest extends TestCase
{
    private function entry(string $note): Entry
    {
        $at = new DateTimeImmutable('2026-12-04T10:00:00+00:00');

        return new Entry('01KBQ8Z0000000000000000001', '01KBQ8Z0000000000000000000', new ItemRef('game', '1817'), $note, 'bob', $at, $at);
    }

    public function testTheNoteIsTrimmedAndKeepsItsLineBreaks(): void
    {
        self::assertSame("Long.\nWorth it.", $this->entry(" Long.\r\nWorth it. \n")->note);
        self::assertSame(1000, mb_strlen($this->entry(str_repeat('é', 1000))->note));
    }

    public function testANoteTooLongIsRefused(): void
    {
        $this->expectException(InvalidCuratedList::class);
        $this->expectExceptionMessageIs('The note of an entry is at most 1000 characters, without a control character other than a line break.');

        $this->entry(str_repeat('a', 1001));
    }

    public function testANoteWithAControlCharacterIsRefused(): void
    {
        $this->expectException(InvalidCuratedList::class);

        Entry::note("a\tb");
    }

    public function testTheNoteIsChangedIntoANewEntry(): void
    {
        $entry = $this->entry('Long.');
        $later = new DateTimeImmutable('2026-12-05T10:00:00+00:00');
        $changed = $entry->withNote(' Short. ', $later, 'ada');

        self::assertSame('Short.', $changed->note);
        self::assertSame('Long.', $entry->note);
        self::assertSame($entry->id, $changed->id);
        self::assertSame($entry->list, $changed->list);
        self::assertSame($entry->item, $changed->item);
        self::assertSame($entry->addedBy, $changed->addedBy);
        self::assertSame($entry->addedAt, $changed->addedAt);
        self::assertSame($later, $changed->updatedAt);
        self::assertSame(['bob', 'ada'], [$entry->noteBy, $changed->noteBy]);
    }

    public function testTheAuthorOfANoteStaysUntilItsTextChanges(): void
    {
        $later = new DateTimeImmutable('2026-12-05T10:00:00+00:00');
        $entry = $this->entry('Long.');

        self::assertSame('bob', $entry->withNote(" Long.\n", $later, 'ada')->noteBy);
        self::assertNull($entry->withNote(' ', $later, 'ada')->noteBy, 'Nobody wrote an empty note.');
        self::assertNull($this->entry('')->noteBy);
        self::assertSame('ada', $this->entry('')->withNote('Hers.', $later, 'ada')->noteBy);
    }

    public function testANoteWhoseAuthorIsNotToldIsThatOfWhoAddedAnEntryNeverChanged(): void
    {
        $at = new DateTimeImmutable('2026-12-04T10:00:00+00:00');
        $entry = static fn (DateTimeImmutable $updatedAt, ?string $noteBy = null): Entry => new Entry('E1', 'L1', new ItemRef('game', '1'), 'Long.', 'bob', $at, $updatedAt, $noteBy);

        self::assertSame('bob', $entry(new DateTimeImmutable('2026-12-04T11:00:00+01:00'))->noteBy);
        self::assertSame('ada', $entry($at, 'ada')->noteBy);

        $changed = $entry($at->modify('+1 day'));
        self::assertNull($changed->noteBy);
        self::assertNull($changed->withNote('Long.', $at->modify('+2 days'), 'ada')->noteBy, 'Giving it back unchanged does not make it theirs.');
    }

    public function testAnEntryIsExported(): void
    {
        self::assertSame([
            'id' => '01KBQ8Z0000000000000000001',
            'type' => 'game',
            'item' => '1817',
            'note' => 'Long.',
            'added_by' => 'bob',
            'added_at' => '2026-12-04T10:00:00+00:00',
            'updated_at' => '2026-12-04T10:00:00+00:00',
        ], $this->entry('Long.')->toArray());
    }
}
