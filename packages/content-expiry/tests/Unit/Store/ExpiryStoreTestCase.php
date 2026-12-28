<?php

declare(strict_types=1);

namespace Phil\ContentExpiry\Tests\Unit\Store;

use LogicException;
use Phil\ContentBundle\Domain\ValueObject\ContentReference;
use Phil\ContentExpiry\Contract\ExpiryStore;
use Phil\ContentExpiry\Exception\ContentChanged;
use Phil\ContentExpiry\Internal\Text;
use Phil\ContentExpiry\Record\ClosureReason;
use Phil\ContentExpiry\Record\ExpiryRecord;
use Phil\ContentExpiry\Record\ReminderStage;
use Phil\ContentExpiry\Tests\Unit\Fixture\World;
use PHPUnit\Framework\TestCase;

/**
 * What every store of the records does.
 */
abstract class ExpiryStoreTestCase extends TestCase
{
    abstract protected function store(): ExpiryStore;

    public function testASaveChangesNoOtherRecord(): void
    {
        $store = $this->store();
        $saved = $store->save(new ExpiryRecord(World::page('en'), reviewer: 'ada'));
        $store->save(new ExpiryRecord(World::page('fr'), reviewer: 'bob'));
        $store->save(new ExpiryRecord(World::page('en', '2'), reviewer: 'bob'));
        $store->save($saved);

        self::assertSame(['ada', 'bob', 'bob'], array_map(static fn (ExpiryRecord $record): ?string => $record->reviewer, $store->openAfter(null, 10)));
        self::assertSame([2, 1, 1], array_map(static fn (ExpiryRecord $record): int => $record->revision, [...$store->findAll(World::page()->reference), ...$store->findAll(World::page('en', '2')->reference)]));
    }

    public function testARecordComesBackWhole(): void
    {
        $store = $this->store();
        $record = new ExpiryRecord(
            World::page('fr_CA', 'a_B-9'),
            World::at('2027-01-01 00:00:01'),
            0,
            'ada',
            30,
            World::at('2027-01-02 00:00:02'),
            'bob',
            4,
            World::at('2027-01-03 00:00:03'),
            World::at('2027-01-04 00:00:04'),
            ReminderStage::Soon,
            World::at('2027-01-05 00:00:05'),
            World::at('2027-01-06 00:00:06'),
            'move',
            'Années 80 🎲',
            World::at('2027-01-07 00:00:07'),
            World::at('2027-01-08 00:00:08'),
            ClosureReason::ContentDeleted,
            'Refusé 🎲',
            3,
            World::at('2027-01-09 00:00:09'),
            World::at('2027-01-10 00:00:10'),
        );

        $saved = $store->save($record);

        self::assertEquals($record->saved(), $saved);
        self::assertSame(1, $saved->revision);
        self::assertEquals($saved, $store->find($record->publication));
        self::assertEquals([$saved], $store->findAll($record->publication->reference));

        // Every column is written again by the next save.
        $bare = $store->save(new ExpiryRecord($record->publication, revision: 1));
        self::assertSame(2, $bare->revision);
        self::assertEquals($bare, $store->find($record->publication));
    }

    public function testARecordIsFoundByItsContentAndItsLanguage(): void
    {
        $store = $this->store();

        foreach ([['fr', '1', 'page'], ['en', '1', 'page'], ['en', '2', 'page'], ['en', '1', 'news']] as [$locale, $id, $kind]) {
            $store->save(new ExpiryRecord(World::page($locale, $id, $kind)));
        }

        self::assertNull($store->find(World::page('fr_CA')));
        self::assertSame(['page:1@en', 'page:1@fr'], $this->names($store->findAll(ContentReference::of('page', '1'))));
        self::assertSame([], $store->findAll(ContentReference::of('page', '3')));
    }

    /**
     * MySQL and MariaDB fold case and accents, and pad with spaces, unless told otherwise.
     */
    public function testIdentifiersAreComparedByteForByte(): void
    {
        $store = $this->store();
        $store->save(new ExpiryRecord(World::page('en', 'abc'), reviewer: 'ada'));
        $store->save(new ExpiryRecord(World::page('en', 'ABC'), reviewer: 'Ada', verifiedAt: World::at('2027-01-01'), verifiedBy: 'ADA'));

        self::assertSame('ada', $store->find(World::page('en', 'abc'))?->reviewer);
        self::assertSame('Ada', $store->find(World::page('en', 'ABC'))?->reviewer);
        self::assertSame(['page:abc@en'], $this->names($store->ofPerson('ada')));

        foreach (['adà', 'ada ', "ada\0", ''] as $other) {
            self::assertSame([], $store->ofPerson($other));
            $store->forget($other);
        }

        self::assertSame('ada', $store->find(World::page('en', 'abc'))->reviewer);
        $store->forget('Ada');
        self::assertSame(['page:abc@en'], $this->names($store->ofPerson('ada')));
        self::assertSame(['page:ABC@en'], $this->names($store->ofPerson('ADA')));
    }

    public function testARecordIsSavedAtTheRevisionItWasRead(): void
    {
        $store = $this->store();
        $first = $store->save(new ExpiryRecord(World::page()));
        $store->save($first->reviewedBy('ada', null));

        foreach ([$first->reviewedBy('eve', null), new ExpiryRecord(World::page()), new ExpiryRecord(World::page('fr'), revision: 1)] as $stale) {
            try {
                $store->save($stale);
                self::fail('A stale record was saved.');
            } catch (ContentChanged $contentChanged) {
                self::assertSame(\sprintf('The expiry record of %s changed in the meantime.', Text::name($stale->publication)), $contentChanged->getMessage());
            }
        }

        self::assertSame('ada', $store->find(World::page())?->reviewer);
        self::assertNull($store->find(World::page('fr')));
    }

    /**
     * PostgreSQL refuses every statement of a transaction after one that failed.
     */
    public function testARecordCreatedMeanwhileLeavesTheTransactionUsable(): void
    {
        $store = $this->store();
        $store->save(new ExpiryRecord(World::page()));

        $store->atomically(static function () use ($store): void {
            try {
                $store->save(new ExpiryRecord(World::page()));
                self::fail('Two records were created.');
            } catch (ContentChanged) {
                $store->save(new ExpiryRecord(World::page('fr')));
            }
        });

        self::assertNotNull($store->find(World::page('fr')));
    }

    public function testAWorkIsDoneWholeOrNotAtAll(): void
    {
        $store = $this->store();
        self::assertSame('done', $store->atomically(static fn (): string => 'done'));

        try {
            $store->atomically(static function () use ($store): never {
                $store->save(new ExpiryRecord(World::page()));

                throw new LogicException('Refused.');
            });
        } catch (LogicException $logicException) {
            self::assertSame('Refused.', $logicException->getMessage());
        }

        self::assertNull($store->find(World::page()));
    }

    public function testRemindersComeAtTheirSecondTheSoonestFirst(): void
    {
        $store = $this->store();
        $record = static fn (string $id, string $remind, string $review, ReminderStage $stage = ReminderStage::None): ExpiryRecord => new ExpiryRecord(World::page('en', $id), remindAt: World::at($remind), nextReviewAt: World::at($review), reminded: $stage);

        $store->save($record('late', '2027-01-01', '2027-01-20'));
        $store->save($record('sooner', '2027-01-01', '2027-01-15'));
        $store->save($record('tie', '2027-01-01', '2027-01-15'));
        $store->save($record('second', '2027-01-01', '2027-01-10', ReminderStage::Soon));
        $store->save($record('waits', '2027-01-01', '2027-01-10 00:00:01', ReminderStage::Soon));
        $store->save($record('told', '2027-01-01', '2027-01-02', ReminderStage::Overdue));
        $store->save($record('not-yet', '2027-01-10 00:00:01', '2027-01-20'));
        $store->save($record('closed', '2027-01-01', '2027-01-02')->closed(World::at('2027-01-01'), ClosureReason::ContentDeleted));
        $store->save(new ExpiryRecord(World::page('en', 'undated')));

        $now = World::at('2027-01-10');

        self::assertSame(['page:second@en', 'page:sooner@en', 'page:tie@en', 'page:late@en'], $this->names($store->dueForReminder($now, 10)));
        self::assertSame(['page:second@en', 'page:sooner@en'], $this->names($store->dueForReminder($now, 2)));
        self::assertContains('page:not-yet@en', $this->names($store->dueForReminder(World::at('2027-01-10 00:00:01'), 10)));
    }

    /**
     * Each page starts after the last record of the one before: whatever the order of the database, none is skipped.
     */
    public function testEveryOpenRecordIsGoneThroughOnce(): void
    {
        $store = $this->store();
        $names = [];

        foreach (['42', '9', 'a-b', 'a_b', 'A-b', 'ab', 'aB'] as $id) {
            foreach (['page', 'news', 'page_two'] as $kind) {
                foreach (['en', 'fr', 'fr_CA'] as $locale) {
                    $store->save(new ExpiryRecord(World::page($locale, $id, $kind)));
                    $names[] = $kind.':'.$id.'@'.$locale;
                }
            }
        }

        $store->save(new ExpiryRecord(World::page('en', 'gone'), closedAt: World::at('2027-01-01'), closure: ClosureReason::ContentDeleted));

        foreach ([1, 7, 62, 63, 64] as $size) {
            $seen = [];
            $after = null;

            do {
                $records = $store->openAfter($after, $size);
                self::assertLessThanOrEqual($size, \count($records));
                $seen = [...$seen, ...$this->names($records)];
                $after = array_last($records)?->publication;
            } while ($size === \count($records));

            self::assertSameSize($names, $seen);
            self::assertEqualsCanonicalizing($names, $seen);
        }
    }

    public function testAPersonIsForgottenEverywhere(): void
    {
        $store = $this->store();
        $verified = ['verifiedAt' => World::at('2027-01-01'), 'verifiedVersion' => 2];
        $reviews = $store->save(new ExpiryRecord(World::page('en'), ...$verified, reviewer: 'ada', verifiedBy: 'bob'));
        $store->save(new ExpiryRecord(World::page('fr'), ...$verified, reviewer: 'bob', verifiedBy: 'ada'));
        $store->save(new ExpiryRecord(World::page('fr_CA'), ...$verified, reviewer: 'ada', verifiedBy: 'ada'));

        self::assertSame(['page:1@en', 'page:1@fr', 'page:1@fr_CA'], $this->names($store->ofPerson('ada')));
        self::assertSame(['page:1@en', 'page:1@fr'], $this->names($store->ofPerson('bob')));

        $store->forget('ada');

        self::assertSame([], $store->ofPerson('ada'));
        self::assertSame(['page:1@en', 'page:1@fr'], $this->names($store->ofPerson('bob')));
        self::assertEquals(World::at('2027-01-01'), $store->find(World::page('fr_CA'))?->verifiedAt);

        // A request that read the name before must not write it back.
        $this->expectException(ContentChanged::class);
        $store->save($reviews);
    }

    /**
     * @param list<ExpiryRecord> $records
     *
     * @return list<string>
     */
    private function names(array $records): array
    {
        return array_map(static fn (ExpiryRecord $record): string => Text::name($record->publication), $records);
    }
}
