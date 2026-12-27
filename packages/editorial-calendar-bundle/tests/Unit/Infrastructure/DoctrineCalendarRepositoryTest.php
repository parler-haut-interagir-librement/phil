<?php

declare(strict_types=1);

namespace Phil\EditorialCalendarBundle\Tests\Unit\Infrastructure;

use DateTimeImmutable;
use Phil\EditorialCalendar\AuthorId;
use Phil\EditorialCalendar\ItemState;
use Phil\EditorialCalendar\PlannedItem;
use Phil\EditorialCalendar\PublicationBatch;
use Phil\EditorialCalendarBundle\Domain\DueEntry;
use Phil\EditorialCalendarBundle\Domain\Enum\Refusal;
use Phil\EditorialCalendarBundle\Domain\Model\EditorialBatch;
use Phil\EditorialCalendarBundle\Domain\Model\EditorialItem;
use Phil\EditorialCalendarBundle\Domain\Model\FeedToken;
use Phil\EditorialCalendarBundle\Infrastructure\Doctrine\DoctrineCalendarRepository;
use Phil\EditorialCalendarBundle\Infrastructure\Doctrine\LockedCalendar;
use Phil\EditorialCalendarBundle\Tests\Unit\Fixture\AssertsRefusal;
use Phil\EditorialCalendarBundle\Tests\Unit\Fixture\World;
use Phil\Resource\ResourceReference;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use Symfony\Component\Uid\Uuid;

#[CoversClass(DoctrineCalendarRepository::class)]
#[CoversClass(DueEntry::class)]
#[CoversClass(LockedCalendar::class)]
final class DoctrineCalendarRepositoryTest extends TestCase
{
    use AssertsRefusal;

    private World $world;

    protected function setUp(): void
    {
        $this->world = new World();
    }

    public function testAnIdentifierIsReadWhateverItsCase(): void
    {
        $item = $this->world->item('One', ItemState::Ready);
        $batch = $this->world->batch('Batch', null, $item);
        $this->world->entityManager->clear();
        self::assertSame($item->id, $this->world->calendar->item(strtoupper($item->id))?->id);
        self::assertSame($batch->id, $this->world->calendar->batch(strtoupper($batch->id))?->id);
        self::assertCount(1, $this->world->calendar->itemsOf(strtoupper($batch->id)));
        $revision = $this->world->read($item->id)->revision();
        $this->world->planner->edit(strtoupper($item->id), $revision, World::input('Two', 'article:one'));
        $this->world->planner->changeBatch(strtoupper($batch->id), $this->world->readBatch($batch->id)->revision(), 'Other', null);
        self::assertSame(['Two' => 'ready'], $this->world->states($batch->id));
    }

    public function testTheOrderOfABatchThenOfAnIdentifier(): void
    {
        $batch = new EditorialBatch(Uuid::v7()->toRfc4122(), 'Batch', World::at('2026-05-07'));
        $this->world->entityManager->persist($batch);

        foreach ([['d', 1], ['c', 2], ['a', 3], ['b', 3]] as [$letter, $place]) {
            $item = $this->entity('0197a000-0000-7000-8000-00000000000'.$letter, ItemState::Scheduled, '2026-05-07');
            $item->joinBatch($batch->id, $place);
            $this->world->entityManager->persist($item);
        }

        $this->world->entityManager->flush();
        $this->world->entityManager->clear();

        $order = ['d', 'c', 'a', 'b'];
        $letters = static fn (array $items): array => array_map(static fn (EditorialItem $item): string => substr($item->id, -1), $items);
        self::assertSame($order, $letters($this->world->calendar->itemsOf($batch->id)));

        $locked = [];
        $this->world->calendar->changeBatch($batch->id, static function (EditorialBatch $batch, array $items) use (&$locked): void { $locked = $items; });
        self::assertSame($order, $letters($locked));

        $window = $this->world->calendar->between(World::at('2026-05-07'), World::at('2026-05-08'), 1);
        self::assertSame($order, array_map(static fn (string $id): string => substr($id, -1), $window->calendar->batches()[0]->items));
        self::assertFalse($window->truncated, 'the bound is on the batches, not on their items');
        self::assertCount(4, $window->revisions);
    }

    public function testThePagesOfAListKeepTheirOrder(): void
    {
        foreach ([['2026-05-09', 'c'], [null, 'e'], ['2026-05-08', 'b'], ['2026-05-08', 'a'], [null, 'd']] as [$at, $letter]) {
            $batch = new EditorialBatch('0197a000-0000-7000-8000-00000000000'.$letter, $letter, null === $at ? null : World::at($at));
            $item = $this->entity(Uuid::v7()->toRfc4122(), ItemState::Ready, null);
            $item->joinBatch($batch->id, 1);
            $this->world->entityManager->persist($batch);
            $this->world->entityManager->persist($item);
        }

        // A batch left without an item by hand, in the table, is not one.
        $this->world->entityManager->persist(new EditorialBatch(Uuid::v7()->toRfc4122(), 'empty', null));
        $this->world->entityManager->flush();

        $titles = static fn (array $batches): array => array_map(static fn (EditorialBatch $batch): string => $batch->title(), $batches);
        self::assertSame(['a', 'b', 'c', 'd', 'e'], $titles($this->world->calendar->openBatches(10)));
        self::assertSame(['b', 'c'], $titles($this->world->calendar->openBatches(2, 1)));
        self::assertSame(5, $this->world->calendar->countOpenBatches());
        self::assertSame([], $this->world->calendar->between(World::at('2020-01-01'), World::at('2030-01-01'), 10)->calendar->manualBatches());
    }

    public function testWhatIsWithoutAPlace(): void
    {
        foreach (ItemState::cases() as $state) {
            if (!\in_array($state, [ItemState::Scheduled, ItemState::Published], true)) {
                $this->world->item($state->value, $state);
            }
        }

        $this->world->item('Dated', at: '2026-05-07');
        $this->world->batch('Batch', null, $this->world->item('In batch'));
        self::assertSame(['idea', 'drafting', 'ready'], World::titles(...$this->world->calendar->unplaced(10)));
        self::assertSame(['drafting'], World::titles(...$this->world->calendar->unplaced(1, 1)));
        self::assertSame(3, $this->world->calendar->countUnplaced());
    }

    /**
     * At one moment, a batch before an item, then in the order of the identifiers.
     */
    public function testWhatIsDue(): void
    {
        $manager = $this->world->entityManager;
        $batch = new EditorialBatch('0197a000-0000-7000-8000-00000000000f', 'Batch', World::at('2026-05-06 10:00'));
        $manager->persist($batch);
        $member = $this->entity(Uuid::v7()->toRfc4122(), ItemState::Scheduled, '2026-05-06 09:00');
        $member->joinBatch($batch->id, 1);

        $manager->persist($member);

        foreach (['b' => '2026-05-06 10:00', 'a' => '2026-05-06 10:00', 'c' => '2026-05-06 09:30', 'd' => '2026-05-06 12:00:01'] as $letter => $at) {
            $manager->persist($this->entity('0197a000-0000-7000-8000-00000000000'.$letter, ItemState::Scheduled, $at));
        }

        $manager->flush();
        $due = fn (int $limit, int $max = 3): array => array_map(static fn (DueEntry $entry): string => substr($entry->id, -1), $this->world->calendar->due(World::at('2026-05-06 12:00'), $max, $limit));
        self::assertSame(['c', 'f', 'a', 'b'], $due(10));
        self::assertSame(['c', 'f'], $due(2));

        $entries = $this->world->calendar->due(World::at('2026-05-06 12:00'), 3, 2);
        self::assertSame([[false, '2026-05-06 09:30', 0], [true, '2026-05-06 10:00', 0]], array_map(static fn (DueEntry $entry): array => [$entry->batch, $entry->at->format('Y-m-d H:i'), $entry->attempts], $entries));
        $this->world->calendar->recordFailure($entries[0]);
        $this->world->calendar->recordFailure($entries[1]);
        self::assertSame(['a', 'b'], $due(10, 1));
        self::assertSame([1, 1], array_map(static fn (DueEntry $entry): int => $entry->attempts, $this->world->calendar->due(World::at('2026-05-06 12:00'), 2, 2)));
    }

    public function testTheItemsOfAnAuthorByParts(): void
    {
        foreach (['A', 'B', 'C'] as $title) {
            $this->world->item($title);
        }

        $this->world->item('Other', author: 'bob');
        $ada = new AuthorId('ada');
        $first = $this->world->calendar->ofAuthor($ada, 2);
        self::assertSame(['A', 'B'], World::titles(...$first));
        self::assertSame(['C'], World::titles(...$this->world->calendar->ofAuthor($ada, 2, $first[1]->id)));
    }

    public function testAnAuthorIsReplacedEverywhere(): void
    {
        for ($number = 0; $number < 205; ++$number) {
            $this->world->entityManager->persist($this->entity(Uuid::v7()->toRfc4122(), ItemState::Idea, null));
        }

        $this->world->entityManager->flush();
        $this->world->entityManager->clear();

        $bob = $this->world->item('Other', author: 'bob');
        $this->world->calendar->replaceAuthor(new AuthorId('ada'), new AuthorId('erased'));
        $counts = $this->world->entityManager->getConnection()->fetchAllKeyValue('SELECT author, COUNT(*) FROM phil_editorial_item GROUP BY author ORDER BY author');
        self::assertEquals(['bob' => 1, 'erased' => 205], $counts);
        self::assertEquals([1, 2], $this->world->entityManager->getConnection()->fetchFirstColumn('SELECT DISTINCT revision FROM phil_editorial_item ORDER BY revision'));
        self::assertSame(1, $this->world->read($bob->id)->revision());
    }

    /**
     * What was read before a change made by a statement is read again after it.
     */
    public function testWhatAStatementChangesIsReadAgain(): void
    {
        $item = $this->world->item('One', ItemState::Scheduled, '2026-05-06');
        $this->world->calendar->recordFailure($this->world->calendar->due(World::at('2026-05-07'), 3, 1)[0]);
        self::assertSame(1, $this->world->read($item->id)->attempts());
        $this->world->calendar->replaceAuthor(new AuthorId('ada'), new AuthorId('erased'));
        self::assertSame('erased', $this->world->read($item->id)->item()->author->value);
    }

    /**
     * An item moved to another batch between the list and the lock is not changed on what was read of it.
     */
    public function testAnItemThatChangedBatchBeforeItsLockIsStale(): void
    {
        $item = $this->world->item('One', ItemState::Ready);
        $connection = $this->world->entityManager->getConnection();
        $batch = new EditorialBatch(Uuid::v7()->toRfc4122(), 'Batch', null);
        $connection->executeStatement("UPDATE phil_editorial_item SET batch_id = 'gone', batch_place = 1");
        self::assertRefused(Refusal::Stale, fn (): mixed => $this->world->planner->edit($item->id, $item->revision(), World::input('Two', 'article:one')));
        self::assertNull($this->world->calendar->batch($batch->id));
    }

    /**
     * What a publisher left in the entity manager goes with its failure, where a refusal lets go of the calendar only.
     */
    public function testWhatIsForgottenAfterAFailure(): void
    {
        $item = $this->world->item('One', ItemState::Ready);
        $token = new FeedToken('ada', str_repeat('a', 64), World::at('2026-05-06'));
        $this->world->tokens->replace($token);
        $manager = $this->world->entityManager;
        $batch = $this->world->batch('Batch', null, $this->world->item('Two', ItemState::Ready));
        $item = $this->world->read($item->id);

        self::assertRefused(Refusal::Stale, fn (): mixed => $this->world->planner->reschedule($item->id, 0, null));
        self::assertSame([false, false, true], [$manager->contains($item), $manager->contains($batch), $manager->contains($token)]);

        try {
            $this->world->calendar->changeItem($item->id, static function (): never { throw new RuntimeException('Failed.'); });
            self::fail('The failure was hidden.');
        } catch (RuntimeException) {
            self::assertFalse($manager->contains($token));
        }

        self::assertFalse($manager->getConnection()->isTransactionActive());
        self::assertTrue($this->world->calendar->isUsable());
        $manager->close();
        self::assertFalse($this->world->calendar->isUsable());
    }

    public function testManyBatchesAreReadInFewQueries(): void
    {
        for ($number = 0; $number < 501; ++$number) {
            $batch = new EditorialBatch(Uuid::v7()->toRfc4122(), 'Batch', World::at('2026-05-07'));
            $item = $this->entity(Uuid::v7()->toRfc4122(), ItemState::Ready, null);
            $item->joinBatch($batch->id, 1);
            $this->world->entityManager->persist($batch);
            $this->world->entityManager->persist($item);
        }

        $this->world->entityManager->flush();
        $this->world->entityManager->clear();

        $window = $this->world->calendar->between(World::at('2026-05-07'), new DateTimeImmutable('2026-05-08'), 1000);
        self::assertSame([501, 501], [\count($window->calendar->batches()), \count($window->calendar->items())]);
        self::assertCount(501, array_filter($window->calendar->batches(), static fn (PublicationBatch $batch): bool => 1 === \count($batch->items)));
    }

    private function entity(string $id, ItemState $state, ?string $at): EditorialItem
    {
        return new EditorialItem(PlannedItem::restore($id, ResourceReference::of('article', substr($id, -4)), 'Item', 'en', new AuthorId('ada'), $state, null === $at ? null : World::at($at)));
    }
}
