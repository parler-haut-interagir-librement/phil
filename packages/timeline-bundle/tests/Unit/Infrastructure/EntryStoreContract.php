<?php

declare(strict_types=1);

namespace Phil\TimelineBundle\Tests\Unit\Infrastructure;

use Phil\TimelineBundle\Domain\Contract\EntryStoreInterface;
use Phil\TimelineBundle\Domain\FuzzyDate;
use Phil\TimelineBundle\Domain\ValueObject\Entry;
use Phil\TimelineBundle\Domain\ValueObject\Place;
use PHPUnit\Framework\TestCase;

/**
 * What every store of the entries written by hand keeps to.
 */
abstract class EntryStoreContract extends TestCase
{
    abstract protected function store(): EntryStoreInterface;

    public function testAnEntryIsKeptWithEveryPart(): void
    {
        $store = $this->store();
        $entry = new Entry('e1', 'First talk', FuzzyDate::parse('2024-05-14T09:30~'), FuzzyDate::parse('2024-06'), 'talks', 'A summary', 'https://example.com/a', new Place('quebec', 'Québec', 46.81, -71.21));
        $store->save('career', $entry);

        $found = $store->find('career', 'e1');

        self::assertNotNull($found);
        self::assertSame(['e1', 'First talk', '2024-05-14T09:30~', '2024-06', 'talks', 'A summary', 'https://example.com/a'], [$found->id, $found->title, $found->date->toString(), $found->end?->toString(), $found->thread, $found->summary, $found->url]);
        self::assertSame(['quebec', 'Québec', 46.81, -71.21], [$found->place?->id, $found->place?->label, $found->place?->latitude, $found->place?->longitude]);
    }

    public function testAnEntryWithoutItsOptionalPartsIsKept(): void
    {
        $store = $this->store();
        $store->save('career', new Entry('e1', 'E', FuzzyDate::parse('18XX'), place: new Place('nowhere', 'Nowhere')));

        $found = $store->find('career', 'e1');

        self::assertNotNull($found);
        self::assertSame([null, null, null, null], [$found->end, $found->thread, $found->summary, $found->url]);
        self::assertSame(['nowhere', null, null], [$found->place?->id, $found->place?->latitude, $found->place?->longitude]);
        self::assertNull($store->find('career', 'e2'));
        self::assertNull($store->find('other', 'e1'));
    }

    public function testSavingAgainReplacesTheEntryOfThatIdentifier(): void
    {
        $store = $this->store();
        $store->save('career', new Entry('e1', 'Old', FuzzyDate::parse('2001')));
        $store->save('career', new Entry('e1', 'New', FuzzyDate::parse('2002')));

        self::assertSame('New', $store->find('career', 'e1')?->title);
        self::assertCount(1, $store->entries('career', 10));
    }

    public function testIdentifiersAreKeptByTimelineAndCompareByteByByte(): void
    {
        $store = $this->store();
        $store->save('career', new Entry('e1', 'Career', FuzzyDate::parse('2001')));
        $store->save('world', new Entry('e1', 'World', FuzzyDate::parse('2001')));
        $store->save('career', new Entry('E1', 'Upper', FuzzyDate::parse('2001')));

        self::assertSame('Career', $store->find('career', 'e1')?->title);
        self::assertSame('World', $store->find('world', 'e1')?->title);
        self::assertSame('Upper', $store->find('career', 'E1')?->title);
    }

    public function testEntriesComeEarliestFirstThenByIdentifierUpToTheLimit(): void
    {
        $store = $this->store();
        $store->save('career', new Entry('c', 'C', FuzzyDate::parse('2001')));
        $store->save('career', new Entry('b', 'B', FuzzyDate::parse('1999..')));
        $store->save('career', new Entry('a', 'A', FuzzyDate::parse('2001-01-01')));
        $store->save('career', new Entry('d', 'D', FuzzyDate::parse('-0500')));
        $store->save('other', new Entry('o', 'O', FuzzyDate::parse('1000')));

        self::assertSame(['d', 'b', 'a', 'c'], $this->ids($store->entries('career', 10)));
        self::assertSame(['d', 'b'], $this->ids($store->entries('career', 2)));
        self::assertSame([], $store->entries('none', 10));
    }

    public function testEntriesOfTheSameMinuteComeByIdentifierByteByByte(): void
    {
        $store = $this->store();

        foreach (['z', 'y', 'x', '9', '10', 'a', 'B'] as $id) {
            $store->save('career', new Entry($id, $id, FuzzyDate::parse('2001')));
        }

        self::assertSame(['10', '9', 'B', 'a', 'x', 'y', 'z'], $this->ids($store->entries('career', 10)));
    }

    public function testAnEntryIsRemoved(): void
    {
        $store = $this->store();
        $store->save('career', new Entry('e1', 'E', FuzzyDate::parse('2001')));
        $store->save('career', new Entry('e2', 'E', FuzzyDate::parse('2002')));

        self::assertTrue($store->remove('career', 'e1'));
        self::assertFalse($store->remove('career', 'e1'));
        self::assertFalse($store->remove('other', 'e2'));
        self::assertSame(['e2'], $this->ids($store->entries('career', 10)));
    }

    public function testATimelineIsCleared(): void
    {
        $store = $this->store();
        $store->save('career', new Entry('e1', 'E', FuzzyDate::parse('2001')));
        $store->save('career', new Entry('e2', 'E', FuzzyDate::parse('2002')));
        $store->save('world', new Entry('w', 'W', FuzzyDate::parse('2002')));

        self::assertSame(2, $store->clear('career'));
        self::assertSame(0, $store->clear('career'));
        self::assertSame([], $store->entries('career', 10));
        self::assertSame(['w'], $this->ids($store->entries('world', 10)));
    }

    /**
     * @param list<Entry> $entries
     *
     * @return list<string>
     */
    private function ids(array $entries): array
    {
        return array_map(static fn (Entry $entry): string => $entry->id, $entries);
    }
}
