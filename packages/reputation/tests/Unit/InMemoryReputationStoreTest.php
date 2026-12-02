<?php

declare(strict_types=1);

namespace Phil\Reputation\Tests\Unit;

use DateTimeImmutable;
use Phil\Reputation\Entry;
use Phil\Reputation\EntryType;
use Phil\Reputation\InMemoryReputationStore;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(InMemoryReputationStore::class)]
#[CoversClass(Entry::class)]
final class InMemoryReputationStoreTest extends TestCase
{
    public function testEntriesAreFoundReplacedAndRemoved(): void
    {
        $store = new InMemoryReputationStore();
        $entry = $this->entry('a', EntryType::Recognition, 'ada', 'bob');
        $store->add($entry);

        self::assertSame($entry, $store->find('a'));
        self::assertNull($store->find('b'));

        $annulled = $entry->annul();
        $store->add($annulled);

        self::assertSame($annulled, $store->find('a'));
        self::assertSame([$annulled], $store->entriesOf('ada'));

        $store->remove('a');

        self::assertNull($store->find('a'));
        self::assertSame([], $store->entriesOf('ada'));
    }

    public function testAReplacedEntryKeepsItsPlace(): void
    {
        $store = new InMemoryReputationStore();
        $first = $this->entry('1', EntryType::Recognition, 'ada', 'bob');
        $second = $this->entry('2', EntryType::Recognition, 'ada', 'cy');
        $store->add($first);
        $store->add($second);
        $store->add($first->annul());

        self::assertEquals([$first->annul(), $second], $store->entriesOf('ada'));
    }

    public function testAnEntryReplacedForAnotherMemberLeavesTheFormerLedger(): void
    {
        $store = new InMemoryReputationStore();
        $store->add($this->entry('1', EntryType::Recognition, 'ada', 'bob'));

        $moved = $this->entry('1', EntryType::Recognition, 'cy', 'bob');
        $store->add($moved);

        self::assertSame([], $store->entriesOf('ada'));
        self::assertSame([$moved], $store->entriesOf('cy'));
        self::assertSame($moved, $store->find('1'));
    }

    public function testRemovingAnUnknownEntryChangesNothing(): void
    {
        $store = new InMemoryReputationStore();
        $kept = $this->entry('1', EntryType::Recognition, 'ada', 'bob');
        $store->add($kept);
        $store->remove('2');

        self::assertSame([$kept], $store->entriesOf('ada'));
    }

    public function testForgettingAMemberForgetsTheirIdentifiers(): void
    {
        $store = new InMemoryReputationStore();
        $store->add($this->entry('1', EntryType::Recognition, 'ada', 'bob'));
        $store->forgetMember('ada');
        $store->forgetMember('nobody');

        self::assertNull($store->find('1'));
        self::assertSame([], $store->membersRecognizedBy('bob'));
    }

    public function testAMembersEntriesComeInTheOrderTheyWereRecorded(): void
    {
        $store = new InMemoryReputationStore();
        $first = $this->entry('1', EntryType::Recognition, 'ada', 'bob');
        $other = $this->entry('2', EntryType::Recognition, 'cy', 'bob');
        $second = $this->entry('3', EntryType::Correction, 'ada', 'mod');
        $store->add($first);
        $store->add($other);
        $store->add($second);

        self::assertSame([$first, $second], $store->entriesOf('ada'));
    }

    public function testTheRecognitionsBetweenTwoMembersOnADay(): void
    {
        $store = new InMemoryReputationStore();
        $kept = $this->entry('1', EntryType::Recognition, 'ada', 'bob');
        $store->add($kept);
        $store->add($this->entry('2', EntryType::NotHelpful, 'ada', 'bob'));
        $store->add($this->entry('3', EntryType::Recognition, 'ada', 'cy'));
        $store->add($this->entry('4', EntryType::Recognition, 'dee', 'bob'));
        $store->add($this->entry('5', EntryType::Recognition, 'ada', 'bob', '2026-12-02'));
        $store->add($this->entry('6', EntryType::Correction, 'ada', 'bob'));

        self::assertSame([$kept], $store->recognitionsBetween('bob', 'ada', '2026-12-01'));
    }

    public function testForgettingAPeerKeepsTheirCorrections(): void
    {
        $store = new InMemoryReputationStore();
        $store->add($this->entry('1', EntryType::Recognition, 'ada', 'bob'));
        $store->add($this->entry('2', EntryType::Recognition, 'ada', 'bob', '2026-12-02'));
        $store->add($this->entry('3', EntryType::NotHelpful, 'cy', 'bob'));

        $correction = $this->entry('4', EntryType::Correction, 'dee', 'bob');
        $store->add($correction);
        $other = $this->entry('5', EntryType::Recognition, 'ada', 'eve');
        $store->add($other);

        self::assertSame(['ada', 'cy'], $store->membersRecognizedBy('bob'));
        self::assertSame(['ada'], $store->membersRecognizedBy('eve'));

        $store->forgetBy('bob');

        self::assertSame([], $store->membersRecognizedBy('bob'));
        self::assertSame([$other], $store->entriesOf('ada'));
        self::assertSame([], $store->entriesOf('cy'));
        self::assertSame([$correction], $store->entriesOf('dee'));
    }

    public function testForgettingAMemberRemovesOnlyTheirEntries(): void
    {
        $store = new InMemoryReputationStore();
        $store->add($this->entry('1', EntryType::Recognition, 'ada', 'bob'));
        $store->add($this->entry('2', EntryType::Correction, 'ada', 'mod'));

        $kept = $this->entry('3', EntryType::Recognition, 'bob', 'ada');
        $store->add($kept);

        $store->forgetMember('ada');

        self::assertSame([], $store->entriesOf('ada'));
        self::assertSame([$kept], $store->entriesOf('bob'));
    }

    private function entry(string $id, EntryType $type, string $member, string $by, string $day = '2026-12-01'): Entry
    {
        return new Entry($id, $type, $member, EntryType::NotHelpful === $type ? 0 : 10, EntryType::Recognition === $type, $by, new DateTimeImmutable($day.' 10:00:00'), $day, kind: 'helpful', subject: 'answer:1');
    }
}
