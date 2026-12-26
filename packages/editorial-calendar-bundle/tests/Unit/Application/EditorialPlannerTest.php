<?php

declare(strict_types=1);

namespace Phil\EditorialCalendarBundle\Tests\Unit\Application;

use DateTimeInterface;
use Phil\EditorialCalendar\AuthorId;
use Phil\EditorialCalendar\ItemState;
use Phil\EditorialCalendar\PlannedItem;
use Phil\EditorialCalendarBundle\Application\EditorialPlanner;
use Phil\EditorialCalendarBundle\Domain\Enum\Refusal;
use Phil\EditorialCalendarBundle\Domain\Event\ItemChanged;
use Phil\EditorialCalendarBundle\Domain\Event\ItemPlanned;
use Phil\EditorialCalendarBundle\Domain\Event\ItemRemoved;
use Phil\EditorialCalendarBundle\Domain\Event\ItemStateChanged;
use Phil\EditorialCalendarBundle\Domain\Exception\NotFound;
use Phil\EditorialCalendarBundle\Domain\IdeaContent;
use Phil\EditorialCalendarBundle\Domain\Model\EditorialBatch;
use Phil\EditorialCalendarBundle\Domain\Model\EditorialItem;
use Phil\EditorialCalendarBundle\Infrastructure\Doctrine\DoctrineCalendarRepository;
use Phil\EditorialCalendarBundle\Infrastructure\Doctrine\LockedCalendar;
use Phil\EditorialCalendarBundle\Tests\Unit\Fixture\AssertsRefusal;
use Phil\EditorialCalendarBundle\Tests\Unit\Fixture\World;
use Phil\Resource\ResourceReference;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Uid\Uuid;

#[CoversClass(DoctrineCalendarRepository::class)]
#[CoversClass(EditorialBatch::class)]
#[CoversClass(EditorialItem::class)]
#[CoversClass(EditorialPlanner::class)]
#[CoversClass(IdeaContent::class)]
#[CoversClass(LockedCalendar::class)]
#[CoversClass(NotFound::class)]
final class EditorialPlannerTest extends TestCase
{
    use AssertsRefusal;

    private const string NONE = '0197a000-0000-7000-8000-000000000000';

    private World $world;

    protected function setUp(): void
    {
        $this->world = new World();
    }

    public function testAnItemIsPlannedAsAnIdea(): void
    {
        $item = $this->world->planner->plan(World::input(" Un\ttitre ", 'article:42', '2026-05-07 13:30:15.5', 'fr-CA', ' bob ', ' news '));

        $this->world->entityManager->clear();
        $read = $this->world->read($item->id);
        self::assertEquals($item, $read->item());
        self::assertSame(['Un titre', 'article:42', 'fr-CA', 'bob', 'news', ItemState::Idea], [$item->title, $item->content->toString(), $item->locale, $item->author->value, $item->section, $item->state]);
        self::assertSame('2026-05-07T13:30:15.000+00:00', $item->publishAt?->format(DateTimeInterface::RFC3339_EXTENDED));
        self::assertSame([1, 0, null, 0], [$read->revision(), $read->attempts(), $read->batch(), $read->batchPlace()]);
        self::assertEquals([new ItemPlanned($item)], $this->world->dispatcher->take());
    }

    public function testAnIdeaWithoutContentHasAReferenceOfItsOwn(): void
    {
        $item = $this->world->planner->plan(World::input());
        self::assertTrue(IdeaContent::is($item->content));
        self::assertSame($item->id, $item->content->id);
        self::assertNull($item->publishAt);

        self::assertRefused(Refusal::Content, fn (): mixed => $this->world->planner->plan(World::input(content: $item->content->toString())));
        self::assertRefused(Refusal::Content, fn (): mixed => $this->world->planner->edit($item->id, 1, World::input(content: 'editorial_idea:'.self::NONE)));
        self::assertSame('Two', $this->world->planner->edit($item->id, 1, World::input('Two', $item->content->toString()))->title);
    }

    /**
     * @return iterable<string, array{ItemState, ItemState, bool}>
     */
    public static function steps(): iterable
    {
        foreach (ItemState::cases() as $from) {
            foreach (ItemState::cases() as $to) {
                // An idea of the fixture has no content; publishing is not for the planner.
                yield $from->value.' to '.$to->value => [$from, $to, $from->canBecome($to) && ItemState::Published !== $to];
            }
        }
    }

    #[DataProvider('steps')]
    public function testTheWorkflow(ItemState $from, ItemState $to, bool $allowed): void
    {
        $id = $this->world->item('One', $from, '2026-05-07 12:00')->id;
        $revision = $this->world->read($id)->revision();

        if (!$allowed) {
            self::assertRefused(ItemState::Idea === $from && \in_array($to, [ItemState::Ready, ItemState::Scheduled], true) ? Refusal::NoContent : Refusal::Transition, fn (): mixed => $this->world->planner->moveTo($id, $revision, $to));
            self::assertSame([$from, $revision], [$this->world->read($id)->state(), $this->world->read($id)->revision()]);
            self::assertSame([], $this->world->dispatcher->take());

            return;
        }

        $item = $this->world->planner->moveTo($id, $revision, $to);
        $this->world->entityManager->clear();
        self::assertSame([$to, $to, $revision + 1], [$item->state, $this->world->read($id)->state(), $this->world->read($id)->revision()]);
        self::assertEquals([new ItemStateChanged($item, $from)], $this->world->dispatcher->take());
    }

    public function testAnItemWithoutAMomentIsNotScheduled(): void
    {
        $id = $this->world->item('One', ItemState::Ready)->id;
        self::assertRefused(Refusal::MomentRequired, fn (): mixed => $this->world->planner->moveTo($id, $this->world->read($id)->revision(), ItemState::Scheduled));
        self::assertSame(ItemState::Ready, $this->world->read($id)->state());
    }

    /**
     * Each change names the revision it was made on.
     */
    public function testAnOlderRevisionIsRefusedEverywhere(): void
    {
        $id = $this->world->item('One', ItemState::Ready, '2026-05-07 12:00')->id;
        $batch = $this->world->batch('Batch', null, $this->world->item('Two', ItemState::Ready))->id;
        $revision = $this->world->read($id)->revision();
        $of = $this->world->readBatch($batch)->revision();
        $planner = $this->world->planner;

        foreach ([$revision - 1, $revision + 1] as $stale) {
            foreach ([
                static fn (): mixed => $planner->edit($id, $stale, World::input()),
                static fn (): mixed => $planner->moveTo($id, $stale, ItemState::Scheduled),
                static fn (): mixed => $planner->reschedule($id, $stale, null),
                static fn (): mixed => $planner->moveToDay($id, $stale, '2026-05-08'),
                static fn (): mixed => $planner->startBatch('New', null, $id, $stale),
                static fn (): mixed => $planner->joinBatch($id, $stale, $batch),
                static fn (): mixed => $planner->leaveBatch($id, $stale),
                static function () use ($planner, $id, $stale): void { $planner->remove($id, $stale); },
            ] as $change) {
                self::assertRefused(Refusal::Stale, $change);
            }
        }

        foreach ([$of - 1, $of + 1] as $stale) {
            self::assertRefused(Refusal::Stale, static function () use ($planner, $batch, $stale): void { $planner->changeBatch($batch, $stale, 'Other', null); });
            self::assertRefused(Refusal::Stale, static function () use ($planner, $batch, $stale): void { $planner->removeBatch($batch, $stale); });
        }

        self::assertSame([$revision, $of, []], [$this->world->read($id)->revision(), $this->world->readBatch($batch)->revision(), $this->world->dispatcher->take()]);
    }

    public function testWhatDoesNotExist(): void
    {
        $planner = $this->world->planner;
        $id = $this->world->item()->id;

        foreach ([
            ['No such planned item.', static fn (): mixed => $planner->edit(self::NONE, 1, World::input())],
            ['No such planned item.', static fn (): mixed => $planner->startBatch('New', null, self::NONE, 1)],
            ['No such batch.', static fn (): mixed => $planner->joinBatch($id, 1, self::NONE)],
            ['No such batch.', static function () use ($planner): void { $planner->removeBatch(self::NONE, 1); }],
        ] as [$message, $change]) {
            try {
                $change();
                self::fail('Nothing was thrown.');
            } catch (NotFound $notFound) {
                self::assertSame($message, $notFound->getMessage());
            }
        }

        self::assertSame(0, $this->world->calendar->countOpenBatches());
    }

    public function testAnItemIsEdited(): void
    {
        $id = $this->world->item('One', ItemState::Scheduled, '2026-05-07 12:00')->id;
        $revision = $this->world->read($id)->revision();
        self::assertRefused(Refusal::MomentRequired, fn (): mixed => $this->world->planner->edit($id, $revision, World::input(content: 'article:one')));
        self::assertRefused(Refusal::NoContent, fn (): mixed => $this->world->planner->edit($id, $revision, World::input(at: '2026-05-07 12:00')));

        $edited = $this->world->planner->edit($id, $revision, World::input('Two', 'page:2', '2026-05-09 08:00', 'fr', 'bob', 'news'));
        $this->world->entityManager->clear();
        self::assertEquals($edited, $this->world->read($id)->item());
        self::assertSame(['Two', 'page:2', '2026-05-09', 'fr', 'bob', 'news', ItemState::Scheduled], [$edited->title, $edited->content->toString(), $edited->publishAt?->format('Y-m-d'), $edited->locale, $edited->author->value, $edited->section, $edited->state]);
        self::assertEquals([new ItemChanged($edited)], $this->world->dispatcher->take());
    }

    #[DataProvider('done')]
    public function testOnlyTheWordsOfWhatIsDoneChange(ItemState $state, ?string $at): void
    {
        $entity = $this->world->item('One', $state, $at);
        [$id, $revision, $content] = [$entity->id, $entity->revision(), $entity->item()->content->toString()];
        $moment = $entity->item()->publishAt?->format('Y-m-d H:i:s');

        self::assertRefused(Refusal::NotPending, fn (): mixed => $this->world->planner->edit($id, $revision, World::input(content: 'article:other', at: $moment)));
        self::assertRefused(Refusal::NotPending, fn (): mixed => $this->world->planner->edit($id, $revision, World::input(content: $content, at: '2026-06-01')));
        self::assertRefused(Refusal::NotPending, fn (): mixed => $this->world->planner->reschedule($id, $revision, World::at('2026-06-01')));
        self::assertRefused(Refusal::NotPending, fn (): mixed => $this->world->planner->moveToDay($id, $revision, '2026-06-01'));
        self::assertRefused(Refusal::NotPending, fn (): mixed => $this->world->planner->startBatch('New', null, $id, $revision));
        self::assertRefused(Refusal::NotPending, fn (): mixed => $this->world->planner->leaveBatch($id, $revision));
        self::assertSame('Corrected', $this->world->planner->edit($id, $revision, World::input('Corrected', $content, $moment))->title);
        self::assertSame($state, $this->world->read($id)->state());
    }

    /**
     * @return iterable<string, array{ItemState, string|null}>
     */
    public static function done(): iterable
    {
        yield 'published' => [ItemState::Published, '2026-05-05 12:00'];
        yield 'withdrawn' => [ItemState::Withdrawn, null];
        yield 'withdrawn with a moment' => [ItemState::Withdrawn, '2026-05-07 12:00'];
    }

    public function testAnItemIsPlannedForAnotherMoment(): void
    {
        $id = $this->world->item('One', ItemState::Ready, '2026-05-07 12:00')->id;
        self::assertNull($this->world->planner->reschedule($id, $this->world->read($id)->revision(), null)->publishAt);
        $moved = $this->world->planner->reschedule($id, $this->world->read($id)->revision(), World::at('2026-05-08 09:00:00.75'));
        self::assertSame('2026-05-08 09:00:00.000', $moved->publishAt?->format('Y-m-d H:i:s.v'));
        self::assertCount(2, $this->world->dispatcher->take());

        $this->world->planner->moveTo($id, $this->world->read($id)->revision(), ItemState::Scheduled);
        self::assertRefused(Refusal::MomentRequired, fn (): mixed => $this->world->planner->reschedule($id, $this->world->read($id)->revision(), null));
    }

    public function testAnItemMovedToAnotherDayKeepsItsLocalTime(): void
    {
        // 23:30 in Toronto, where the clocks go back on 1 November.
        $id = $this->world->item('One', ItemState::Scheduled, '2026-05-08 03:30')->id;
        self::assertSame('2026-11-03 04:30', $this->world->planner->moveToDay($id, $this->world->read($id)->revision(), '2026-11-02')->publishAt?->format('Y-m-d H:i'));
        self::assertRefused(Refusal::Moment, fn (): mixed => $this->world->planner->moveToDay($id, $this->world->read($id)->revision(), '2026-02-30'));

        $idea = $this->world->item('Two')->id;
        self::assertSame('2026-05-09 16:00', $this->world->planner->moveToDay($idea, 1, '2026-05-09')->publishAt?->format('Y-m-d H:i'));
    }

    public function testAnItemIsRemoved(): void
    {
        $entity = $this->world->item();
        $item = $entity->item();
        $this->world->planner->remove($item->id, 1);
        self::assertNull($this->world->calendar->item($item->id));
        self::assertEquals([new ItemRemoved($item)], $this->world->dispatcher->take());
    }

    public function testABatchStartsWithItsFirstItem(): void
    {
        $id = $this->world->item('One', ItemState::Ready, '2026-05-20 12:00')->id;
        $batch = $this->world->planner->startBatch(' Launch ', World::at('2026-05-10 12:00:00.5'), $id, $this->world->read($id)->revision());
        self::assertEquals([new ItemChanged($this->world->read($id)->item())], $this->world->dispatcher->take());
        $this->world->entityManager->clear();

        $read = $this->world->readBatch($batch);
        self::assertSame(['Launch', '2026-05-10 12:00:00.000', 0], [$read->title(), $read->publishAt()?->format('Y-m-d H:i:s.v'), $read->attempts()]);
        self::assertSame([$batch, 1], [$this->world->read($id)->batch(), $this->world->read($id)->batchPlace()]);
        self::assertRefused(Refusal::Line, fn (): mixed => $this->world->planner->startBatch('  ', null, $id, $this->world->read($id)->revision()), ['%max%' => 500]);
    }

    public function testItemsKeepTheOrderTheyJoinedIn(): void
    {
        $items = array_map(fn (string $title): EditorialItem => $this->world->item($title, ItemState::Ready), ['A', 'B', 'C', 'D']);
        $batch = $this->world->batch('Batch', null, ...\array_slice($items, 0, 3));
        self::assertSame(4, $batch->revision(), 'once made, then once for each item');
        $this->world->planner->leaveBatch($items[0]->id, $this->world->read($items[0]->id)->revision());
        $this->world->planner->joinBatch($items[3]->id, $this->world->read($items[3]->id)->revision(), $batch->id);
        $this->world->planner->joinBatch($items[0]->id, $this->world->read($items[0]->id)->revision(), $batch->id);

        self::assertSame(['B', 'C', 'D', 'A'], array_keys($this->world->states($batch->id)));
        self::assertSame([2, 3, 4, 5], array_map(static fn (EditorialItem $item): int => $item->batchPlace(), $this->world->calendar->itemsOf($batch->id)));
    }

    public function testAnItemIsInOneBatchAtMost(): void
    {
        $item = $this->world->item('One', ItemState::Ready);
        $batch = $this->world->batch('Batch', null, $item)->id;
        $other = $this->world->batch('Other', null, $this->world->item('Two', ItemState::Ready))->id;

        foreach ([$batch, $other] as $into) {
            self::assertRefused(Refusal::InOtherBatch, fn (): mixed => $this->world->planner->joinBatch($item->id, $this->world->read($item->id)->revision(), $into));
        }

        self::assertRefused(Refusal::InBatch, fn (): mixed => $this->world->planner->reschedule($item->id, $this->world->read($item->id)->revision(), null));
        self::assertRefused(Refusal::InBatch, fn (): mixed => $this->world->planner->moveToDay($item->id, $this->world->read($item->id)->revision(), '2026-05-09'));
    }

    public function testABatchHoldsAHundredItems(): void
    {
        $first = $this->world->item('Item 1');
        $batch = $this->world->batch('Batch', null, $first)->id;

        foreach (range(2, 100) as $number) {
            $this->world->entityManager->persist($this->member('Item '.$number, $batch, $number));
        }

        $this->world->entityManager->flush();
        $last = $this->world->item('Too many');
        self::assertRefused(Refusal::BatchFull, fn (): mixed => $this->world->planner->joinBatch($last->id, 1, $batch), ['%max%' => 100]);
        $this->world->planner->remove($first->id, $this->world->read($first->id)->revision());
        $this->world->planner->joinBatch($last->id, 1, $batch);
        self::assertCount(100, $this->world->calendar->itemsOf($batch));
    }

    /**
     * It is not to go out alone, and a batch is never left empty.
     */
    public function testAScheduledItemLeavesReadyWithTheMomentOfItsBatch(): void
    {
        $one = $this->world->item('One', ItemState::Scheduled, '2026-05-20 12:00');
        $two = $this->world->item('Two', ItemState::Drafting, '2026-05-21 12:00');
        $batch = $this->world->batch('Batch', '2026-05-10 12:00', $one, $two);
        $before = $batch->revision();

        $left = $this->world->planner->leaveBatch($one->id, $this->world->read($one->id)->revision());
        self::assertSame([ItemState::Ready, '2026-05-10'], [$left->state, $left->publishAt?->format('Y-m-d')]);
        self::assertEquals([new ItemStateChanged($left, ItemState::Scheduled)], $this->world->dispatcher->take());
        self::assertSame([null, 0, $before + 1], [$this->world->read($one->id)->batch(), $this->world->read($one->id)->batchPlace(), $this->world->readBatch($batch->id)->revision()]);

        $left = $this->world->planner->leaveBatch($two->id, $this->world->read($two->id)->revision());
        self::assertEquals([new ItemChanged($left)], $this->world->dispatcher->take());
        self::assertSame(ItemState::Drafting, $left->state);
        self::assertNull($this->world->calendar->batch($batch->id));
        self::assertRefused(Refusal::Stale, fn (): mixed => $this->world->planner->leaveBatch($two->id, $this->world->read($two->id)->revision()));
    }

    public function testAnItemLeavesABatchByHandWithItsOwnMoment(): void
    {
        $one = $this->world->item('One', ItemState::Ready, '2026-05-20 12:00');
        $this->world->batch('Batch', null, $one);
        self::assertSame('2026-05-20', $this->world->planner->leaveBatch($one->id, $this->world->read($one->id)->revision())->publishAt?->format('Y-m-d'));
    }

    public function testWithdrawingOrRemovingTakesAnItemOut(): void
    {
        [$one, $two, $three] = array_map(fn (string $title): EditorialItem => $this->world->item($title, ItemState::Ready), ['One', 'Two', 'Three']);
        $batch = $this->world->batch('Batch', '2026-05-10 12:00', $one, $two, $three)->id;

        $revision = $this->world->readBatch($batch)->revision();
        self::assertSame(ItemState::Withdrawn, $this->world->planner->moveTo($one->id, $this->world->read($one->id)->revision(), ItemState::Withdrawn)->state);
        self::assertNull($this->world->read($one->id)->batch());
        self::assertSame($revision + 1, $this->world->readBatch($batch)->revision());
        $this->world->planner->remove($two->id, $this->world->read($two->id)->revision());
        self::assertSame(['Three' => 'ready'], $this->world->states($batch));
        self::assertSame($revision + 2, $this->world->readBatch($batch)->revision());
        $this->world->planner->remove($three->id, $this->world->read($three->id)->revision());
        self::assertNull($this->world->calendar->batch($batch));
    }

    /**
     * Whoever changes a batch sees what its items became.
     */
    public function testAChangeOfAnItemTouchesItsBatch(): void
    {
        $item = $this->world->item('One', ItemState::Ready);
        $batch = $this->world->batch('Batch', '2026-05-10 12:00', $item)->id;
        $revision = $this->world->readBatch($batch)->revision();

        $this->world->planner->edit($item->id, $this->world->read($item->id)->revision(), World::input('Two', 'article:one', '2026-07-01'));
        self::assertNull($this->world->read($item->id)->item()->publishAt, 'an item of a batch has no moment of its own to change');
        self::assertSame($revision + 1, $this->world->readBatch($batch)->revision());
        $scheduled = $this->world->planner->moveTo($item->id, $this->world->read($item->id)->revision(), ItemState::Scheduled);
        self::assertSame('2026-05-10', $scheduled->publishAt?->format('Y-m-d'));
        self::assertSame($revision + 2, $this->world->readBatch($batch)->revision());
        self::assertSame($batch, $this->world->read($item->id)->batch());
    }

    public function testABatchIsChanged(): void
    {
        $batch = $this->world->batch('Batch', '2026-05-10 12:00', $this->world->item('One', ItemState::Ready));
        $revision = $batch->revision();
        $this->world->planner->changeBatch($batch->id, $revision, 'Other', null);
        $this->world->entityManager->clear();

        $read = $this->world->readBatch($batch->id);
        self::assertSame(['Other', null, $revision + 1], [$read->title(), $read->publishAt(), $read->revision()]);
        $this->world->planner->changeBatch($batch->id, $revision + 1, 'Other', World::at('2026-05-11 08:00:00.9'));
        self::assertSame('2026-05-11 08:00:00.000', $this->world->readBatch($batch->id)->publishAt()?->format('Y-m-d H:i:s.v'));
    }

    public function testABatchIsRemovedAndItsItemsStay(): void
    {
        $one = $this->world->item('One', ItemState::Scheduled, '2026-05-20 12:00');
        $two = $this->world->item('Two');
        $batch = $this->world->batch('Batch', '2026-05-10 12:00', $one, $two);
        $this->world->planner->removeBatch($batch->id, $batch->revision());

        self::assertNull($this->world->calendar->batch($batch->id));
        [$first, $second] = [$this->world->read($one->id), $this->world->read($two->id)];
        self::assertSame([null, null, ItemState::Ready, ItemState::Idea], [$first->batch(), $second->batch(), $first->state(), $second->state()]);
        self::assertSame(['2026-05-10', '2026-05-10'], [$first->item()->publishAt?->format('Y-m-d'), $second->item()->publishAt?->format('Y-m-d')]);
        self::assertEquals([new ItemStateChanged($first->item(), ItemState::Scheduled), new ItemChanged($second->item())], $this->world->dispatcher->take());
    }

    public function testAPublishedBatchIsClosed(): void
    {
        $item = $this->world->item('One', ItemState::Ready);
        $batch = $this->world->batch('Batch', null, $item)->id;
        $this->world->publications->publishBatch($batch, $this->world->readBatch($batch)->revision());
        $revision = $this->world->readBatch($batch)->revision();
        $other = $this->world->item('Two', ItemState::Ready);

        self::assertRefused(Refusal::BatchDone, function () use ($batch, $revision): void { $this->world->planner->changeBatch($batch, $revision, 'Other', null); });
        self::assertRefused(Refusal::BatchDone, function () use ($batch, $revision): void { $this->world->planner->removeBatch($batch, $revision); });
        self::assertRefused(Refusal::BatchDone, fn (): mixed => $this->world->planner->joinBatch($other->id, $other->revision(), $batch));
        self::assertRefused(Refusal::NotPending, fn (): mixed => $this->world->planner->leaveBatch($item->id, $this->world->read($item->id)->revision()));
    }

    /**
     * The rights on a batch are checked before its lock: an item scheduled meanwhile would escape them.
     */
    public function testTheRevisionOfTheBatchMayBeAskedToo(): void
    {
        [$one, $two, $three] = array_map(fn (string $title): EditorialItem => $this->world->item($title, ItemState::Ready), ['One', 'Two', 'Three']);
        $batch = $this->world->batch('Batch', '2026-05-10 12:00', $one, $two)->id;
        $seen = $this->world->readBatch($batch)->revision();
        $this->world->planner->moveTo($two->id, $this->world->read($two->id)->revision(), ItemState::Scheduled);
        $planner = $this->world->planner;
        [$first, $third] = [$this->world->read($one->id)->revision(), $three->revision()];

        foreach ([
            static fn (): mixed => $planner->moveTo($one->id, $first, ItemState::Withdrawn, $seen),
            static fn (): mixed => $planner->leaveBatch($one->id, $first, $seen),
            static fn (): mixed => $planner->joinBatch($three->id, $third, $batch, $seen),
            static function () use ($planner, $one, $first, $seen): void { $planner->remove($one->id, $first, $seen); },
        ] as $change) {
            self::assertRefused(Refusal::Stale, $change);
        }

        self::assertRefused(Refusal::Stale, static fn (): mixed => $planner->leaveBatch($one->id, $first + 1));
        self::assertRefused(Refusal::Stale, static fn (): mixed => $planner->moveTo($three->id, $third, ItemState::Drafting, 1));

        $planner->joinBatch($three->id, $third, $batch, $seen + 1);
        $planner->leaveBatch($one->id, $first, $seen + 2);
        $planner->moveTo($two->id, $this->world->read($two->id)->revision(), ItemState::Withdrawn, $seen + 3);
        $planner->remove($three->id, $this->world->read($three->id)->revision(), $seen + 4);
        self::assertNull($this->world->calendar->batch($batch));
    }

    /**
     * A refusal leaves nothing half changed for a later flush of the application.
     */
    public function testARefusalIsNeverSavedLater(): void
    {
        $item = $this->world->item('One', ItemState::Ready);
        $batch = $this->world->batch('Batch', null, $this->world->item('Two', ItemState::Ready));
        $batch->change('Half made', null);

        $revision = $item->revision();
        self::assertRefused(Refusal::Stale, fn (): mixed => $this->world->planner->joinBatch($item->id, 0, $batch->id));
        $this->world->entityManager->flush();
        self::assertSame(['Batch', $revision], [$this->world->readBatch($batch->id)->title(), $this->world->read($item->id)->revision()]);
    }

    public function testNoDispatcherIsNeeded(): void
    {
        $planner = new EditorialPlanner($this->world->calendar, $this->world->time);
        $id = $planner->plan(World::input())->id;
        $planner->edit($id, 1, World::input('Two'));
        $planner->moveTo($id, 2, ItemState::Drafting);

        $batch = $planner->startBatch('Batch', null, $id, 3);
        $planner->removeBatch($batch, $this->world->readBatch($batch)->revision());
        $planner->remove($id, $this->world->read($id)->revision());
        self::assertNull($this->world->calendar->item($id));
    }

    private function member(string $title, string $batch, int $place): EditorialItem
    {
        $item = new EditorialItem(PlannedItem::plan(Uuid::v7()->toRfc4122(), ResourceReference::of('article', (string) $place), $title, 'en', new AuthorId('ada')));
        $item->joinBatch($batch, $place);

        return $item;
    }
}
