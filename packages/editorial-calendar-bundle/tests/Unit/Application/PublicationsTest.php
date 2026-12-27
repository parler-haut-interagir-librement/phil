<?php

declare(strict_types=1);

namespace Phil\EditorialCalendarBundle\Tests\Unit\Application;

use Closure;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Override;
use Phil\EditorialCalendar\AuthorId;
use Phil\EditorialCalendar\ItemState;
use Phil\EditorialCalendar\PlannedItem;
use Phil\EditorialCalendar\PublicationBatch;
use Phil\EditorialCalendarBundle\Application\DispatchedEvents;
use Phil\EditorialCalendarBundle\Application\Publications;
use Phil\EditorialCalendarBundle\Application\RunReport;
use Phil\EditorialCalendarBundle\Domain\Enum\Refusal;
use Phil\EditorialCalendarBundle\Domain\Event\BatchPublished;
use Phil\EditorialCalendarBundle\Domain\Event\ItemStateChanged;
use Phil\EditorialCalendarBundle\Domain\Event\PublicationFailed;
use Phil\EditorialCalendarBundle\Domain\Exception\InputRefused;
use Phil\EditorialCalendarBundle\Domain\Model\EditorialBatch;
use Phil\EditorialCalendarBundle\Domain\Model\EditorialItem;
use Phil\EditorialCalendarBundle\Infrastructure\Console\PublishCommand;
use Phil\EditorialCalendarBundle\Infrastructure\Doctrine\DoctrineCalendarRepository;
use Phil\EditorialCalendarBundle\Infrastructure\Doctrine\LockedCalendar;
use Phil\EditorialCalendarBundle\Tests\Unit\Fixture\AssertsRefusal;
use Phil\EditorialCalendarBundle\Tests\Unit\Fixture\World;
use Phil\Resource\ResourceReference;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\EventDispatcher\EventDispatcherInterface;
use RuntimeException;
use Symfony\Component\Console\Application;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Component\Uid\Uuid;

#[CoversClass(DispatchedEvents::class)]
#[CoversClass(DoctrineCalendarRepository::class)]
#[CoversClass(EditorialBatch::class)]
#[CoversClass(EditorialItem::class)]
#[CoversClass(LockedCalendar::class)]
#[CoversClass(Publications::class)]
#[CoversClass(PublishCommand::class)]
#[CoversClass(RunReport::class)]
final class PublicationsTest extends TestCase
{
    use AssertsRefusal;

    private World $world;

    protected function setUp(): void
    {
        $this->world = new World();
    }

    #[DataProvider('states')]
    public function testAnItemIsPublishedByHand(ItemState $state, bool $allowed): void
    {
        $id = $this->world->item('One', $state, '2026-06-01')->id;
        $revision = $this->world->read($id)->revision();
        $this->world->clock->modify('+250 milliseconds');

        if (!$allowed) {
            self::assertRefused(Refusal::Transition, fn (): mixed => $this->publishItem($id, $revision));
            self::assertSame([$state, [], []], [$this->world->read($id)->state(), $this->world->publisher->published, $this->world->dispatcher->take()]);

            return;
        }

        $this->publishItem($id, $revision);
        $this->world->entityManager->clear();
        $read = $this->world->read($id);
        self::assertSame([ItemState::Published, '2026-05-06 12:00:00.000', $revision + 1], [$read->state(), $read->item()->publishAt?->format('Y-m-d H:i:s.v'), $read->revision()]);
        self::assertSame(['One'], $this->world->publisher->published);
        self::assertEquals([new ItemStateChanged($read->item(), $state)], $this->world->dispatcher->take());
    }

    /**
     * @return iterable<string, array{ItemState, bool}>
     */
    public static function states(): iterable
    {
        foreach (ItemState::cases() as $state) {
            yield $state->value => [$state, \in_array($state, [ItemState::Ready, ItemState::Scheduled], true)];
        }
    }

    public function testByHandAnItemIsRefusedWhenStaleOrInABatch(): void
    {
        $item = $this->world->item('One', ItemState::Ready);
        self::assertRefused(Refusal::Stale, fn (): mixed => $this->publishItem($item->id, $item->revision() - 1));
        $batch = $this->world->batch('Batch', null, $item);
        self::assertRefused(Refusal::InBatch, fn (): mixed => $this->publishItem($item->id, $this->world->read($item->id)->revision()));
        self::assertRefused(Refusal::Stale, fn (): mixed => $this->publishBatch($batch->id, $batch->revision() - 1));
        self::assertSame([], $this->world->publisher->published);
    }

    public function testABatchIsPublishedWholeByHandAndTakesThatMoment(): void
    {
        $batch = $this->world->batch('Batch', '2026-06-01', $this->world->item('One', ItemState::Ready), $this->world->item('Two', ItemState::Scheduled, '2026-06-01'));
        $revision = $batch->revision();
        $this->world->clock->modify('+250 milliseconds');
        $this->publishBatch($batch->id, $revision);

        self::assertSame(['One' => 'published', 'Two' => 'published'], $this->world->states($batch->id));
        $read = $this->world->readBatch($batch->id);
        self::assertSame(['2026-05-06 12:00:00.000', $revision + 1, 'Batch'], [$read->publishAt()?->format('Y-m-d H:i:s.v'), $read->revision(), $read->title()]);
        self::assertSame(['One', 'Two'], $this->world->publisher->published);
        $items = $this->world->calendar->itemsOf($batch->id);
        self::assertSame('2026-05-06 12:00:00', $items[0]->item()->publishAt?->format('Y-m-d H:i:s'));
        self::assertEquals([
            new ItemStateChanged($items[0]->item(), ItemState::Ready),
            new ItemStateChanged($items[1]->item(), ItemState::Scheduled),
            new BatchPublished($read->of([$items[0]->id, $items[1]->id])),
        ], $this->world->dispatcher->take());
    }

    public function testABatchWithoutAMomentIsInTheCalendarOncePublished(): void
    {
        $batch = $this->world->batch('Batch', null, $this->world->item('One', ItemState::Ready));
        $this->publishBatch($batch->id, $batch->revision());
        $window = $this->world->calendar->between(World::at('2026-05-06'), World::at('2026-05-07'), 10);
        self::assertSame(['Batch'], array_column($window->calendar->batches(), 'title'));
    }

    public function testABatchWaitsForItsLastItem(): void
    {
        $batch = $this->world->batch('Batch', '2026-05-06 11:00', $this->world->item('One', ItemState::Scheduled, '2026-05-01'), $this->world->item('Two', ItemState::Drafting));
        self::assertEquals(new RunReport(), $this->world->publications->publishDue());
        self::assertRefused(Refusal::BatchItem, fn (): mixed => $this->publishBatch($batch->id, $batch->revision()), ['%title%' => 'Two']);
        self::assertSame(['One' => 'scheduled', 'Two' => 'drafting'], $this->world->states($batch->id));
        self::assertSame([[], [], 0], [$this->world->publisher->published, $this->world->dispatcher->take(), $this->world->readBatch($batch->id)->attempts()]);
    }

    /**
     * The second of three fails: what the first wrote through the same connection goes with it.
     */
    public function testABatchIsPublishedWholeOrNotAtAll(): void
    {
        $batch = $this->world->batch('Batch', '2026-06-01', ...array_map(fn (string $title): EditorialItem => $this->world->item($title, ItemState::Scheduled, '2026-06-01'), ['One', 'Two', 'Three']));
        $revision = $batch->revision();
        $connection = $this->world->entityManager->getConnection();
        $connection->executeStatement('CREATE TABLE article (title VARCHAR(20))');

        $this->world->publisher->before = static function (PlannedItem $item) use ($connection): void {
            $connection->insert('article', ['title' => $item->title]);

            if ('Two' === $item->title) {
                throw new RuntimeException('A secret reason.');
            }
        };

        $refused = self::assertRefused(Refusal::Publisher, fn (): mixed => $this->publishBatch($batch->id, $revision));
        self::assertSame('A secret reason.', $refused->getPrevious()?->getMessage());
        self::assertSame(['One'], $this->world->publisher->published);
        self::assertSame(0, World::number($connection->fetchOne('SELECT COUNT(*) FROM article')));
        self::assertSame(['One' => 'scheduled', 'Two' => 'scheduled', 'Three' => 'scheduled'], $this->world->states($batch->id));
        self::assertSame([$revision, []], [$this->world->readBatch($batch->id)->revision(), $this->world->dispatcher->take()]);
        self::assertSame([['A publication by hand failed.', ['exception' => $refused->getPrevious()]]], $this->world->logged);
    }

    public function testWhatIsDueGoesOutInTheOrderOfTheMoments(): void
    {
        $this->world->item('Now', ItemState::Scheduled, '2026-05-06 12:00');
        $this->world->item('Early', ItemState::Scheduled, '2026-05-06 10:00');
        $this->world->item('Later', ItemState::Scheduled, '2026-05-06 12:00:01');
        $this->world->item('Only ready', ItemState::Ready, '2026-05-06 10:00');
        $this->world->batch('Batch', '2026-05-06 11:00', $this->world->item('In batch', ItemState::Scheduled, '2026-05-06 09:00'));

        self::assertEquals(new RunReport(2), $this->world->publications->publishDue(2));
        self::assertSame(['Early', 'In batch'], $this->world->publisher->published);
        self::assertEquals(new RunReport(1), $this->world->publications->publishDue());
        self::assertSame(['Early', 'In batch', 'Now'], $this->world->publisher->published);
        self::assertEquals(new RunReport(), $this->world->publications->publishDue());
        self::assertCount(4, $this->world->dispatcher->take());
    }

    #[DataProvider('limits')]
    public function testTheLimitIsAtLeastOne(int $limit, int $published): void
    {
        foreach (['One', 'Two', 'Three'] as $title) {
            $this->world->item($title, ItemState::Scheduled, '2026-05-06 10:00');
        }

        self::assertSame($published, $this->world->publications->publishDue($limit)->published);
    }

    /**
     * @return iterable<string, array{int, int}>
     */
    public static function limits(): iterable
    {
        yield 'negative' => [-5, 1];
        yield 'none' => [0, 1];
        yield 'one' => [1, 1];
        yield 'two' => [2, 2];
        yield 'more than there is' => [10, 3];
    }

    public function testTheLimitIsAHundredWhenNoneIsGiven(): void
    {
        foreach (range(1, 101) as $number) {
            $this->world->entityManager->persist(new EditorialItem(PlannedItem::restore(Uuid::v7()->toRfc4122(), ResourceReference::of('article', (string) $number), 'Item', 'en', new AuthorId('ada'), ItemState::Scheduled, World::at('2026-05-06 10:00'))));
        }

        $this->world->entityManager->flush();
        self::assertSame(100, $this->world->publications->publishDue()->published);
    }

    public function testAFailureIsTriedAgainUntilTheAttemptsAreSpent(): void
    {
        $bad = $this->world->item('Bad', ItemState::Scheduled, '2026-05-06 10:00');
        $batch = $this->world->batch('Batch', '2026-05-06 10:30', $this->world->item('Bad too', ItemState::Scheduled, '2026-05-06 09:00'));
        $good = $this->world->item('Good', ItemState::Scheduled, '2026-05-06 11:00');
        $cause = new RuntimeException('Not today.');
        $this->world->publisher->before = static function (PlannedItem $item) use ($cause): void {
            if ('Good' !== $item->title) {
                throw $cause;
            }
        };

        self::assertEquals(new RunReport(1, 2), $this->world->publications->publishDue());
        self::assertEquals([new PublicationFailed($bad->id, false, false, $cause), new PublicationFailed($batch->id, true, false, $cause), new ItemStateChanged($this->world->read($good->id)->item(), ItemState::Scheduled)], $this->world->dispatcher->take());
        self::assertSame([['A due publication failed.', ['id' => $bad->id, 'batch' => false, 'exception' => $cause]], ['A due publication failed.', ['id' => $batch->id, 'batch' => true, 'exception' => $cause]]], $this->world->logged);

        self::assertEquals(new RunReport(0, 2), $this->world->publications->publishDue());
        self::assertFalse($this->world->publications->isSpent($this->world->read($bad->id)->attempts()));
        self::assertEquals([new PublicationFailed($bad->id, false, false, $cause), new PublicationFailed($batch->id, true, false, $cause)], $this->world->dispatcher->take());
        $this->world->takeLog();
        self::assertEquals(new RunReport(0, 2), $this->world->publications->publishDue());
        self::assertEquals([new PublicationFailed($bad->id, false, true, $cause), new PublicationFailed($batch->id, true, true, $cause)], $this->world->dispatcher->take());
        self::assertSame(['A due publication failed for the last time.', 'A due publication failed for the last time.'], array_column($this->world->takeLog(), 0));
        $this->world->entityManager->clear();
        self::assertSame([3, 3], [$this->world->read($bad->id)->attempts(), $this->world->readBatch($batch->id)->attempts()]);
        self::assertTrue($this->world->publications->isSpent(3));
        self::assertEquals(new RunReport(), $this->world->publications->publishDue());

        $this->world->publisher->before = null;
        $this->world->planner->reschedule($bad->id, $this->world->read($bad->id)->revision(), World::at('2026-05-06 11:30'));
        $this->world->planner->changeBatch($batch->id, $this->world->readBatch($batch->id)->revision(), 'Batch', World::at('2026-05-06 11:30'));
        self::assertEquals(new RunReport(2), $this->world->publications->publishDue());
    }

    public function testARefusalOfThePublisherIsAFailure(): void
    {
        $item = $this->world->item('One', ItemState::Scheduled, '2026-05-06 10:00');
        $this->world->publisher->before = static fn (): never => throw InputRefused::because(Refusal::Content);
        self::assertEquals(new RunReport(0, 1), $this->world->publications->publishDue());
        self::assertSame(1, $this->world->read($item->id)->attempts());
    }

    public function testFailuresWithoutALoggerNorAListener(): void
    {
        $item = $this->world->item('One', ItemState::Scheduled, '2026-05-06 10:00');
        $this->world->publisher->before = static fn (): never => throw new RuntimeException('Not today.');
        $publications = new Publications($this->world->calendar, $this->world->clock, $this->world->publisher);
        self::assertEquals(new RunReport(0, 1), $publications->publishDue());
        self::assertRefused(Refusal::Publisher, static function () use ($publications, $item): null {
            $publications->publishItem($item->id, $item->revision());

            return null;
        });
    }

    /**
     * What changed between the list and its lock did not fail.
     */
    public function testWhatChangedSinceTheListIsLeftAlone(): void
    {
        [$first, $moved, $removed, $joined, $back] = array_map(fn (string $title): EditorialItem => $this->world->item($title, ItemState::Scheduled, '2026-05-06 10:00'), ['First', 'Moved', 'Removed', 'Joined', 'Back']);
        $batch = $this->world->batch('Batch', '2026-05-06 11:00', $this->world->item('In batch', ItemState::Scheduled, '2026-05-06 09:00'));
        $gone = $this->world->batch('Gone', '2026-05-06 11:00', $this->world->item('In gone', ItemState::Scheduled, '2026-05-06 09:00'));
        // Outside of its transaction, a listener of the first publication does what another process would.
        $dispatcher = new class(function () use ($moved, $removed, $joined, $back, $batch, $gone): void {
            $planner = $this->world->planner;
            $planner->reschedule($moved->id, $moved->revision(), World::at('2026-05-07'));
            $planner->remove($removed->id, $removed->revision());
            $planner->startBatch('New', World::at('2026-05-07'), $joined->id, $joined->revision());
            $planner->moveTo($back->id, $back->revision(), ItemState::Ready);
            $planner->changeBatch($batch->id, $batch->revision(), 'Batch', World::at('2026-05-07'));
            $planner->removeBatch($gone->id, $gone->revision());
        }) implements EventDispatcherInterface {
            public function __construct(private ?Closure $once)
            {
            }

            #[Override]
            public function dispatch(object $event): object
            {
                [$once, $this->once] = [$this->once, null];

                if ($once instanceof Closure) {
                    $once();
                }

                return $event;
            }
        };

        $publications = new Publications($this->world->calendar, $this->world->clock, $this->world->publisher, 3, new DispatchedEvents($dispatcher));
        self::assertEquals(new RunReport(1), $publications->publishDue());
        self::assertSame(['First'], $this->world->publisher->published);
        self::assertSame([ItemState::Published, 0, 0, 0], [$this->world->read($first->id)->state(), $this->world->read($moved->id)->attempts(), $this->world->read($joined->id)->attempts(), $this->world->read($back->id)->attempts()]);
    }

    /**
     * It is published all the same, is not tried again, and the next ones go out.
     */
    public function testAListenerThatFailsStopsNeitherTheRunNorTheOtherEvents(): void
    {
        $batch = $this->world->batch('Batch', '2026-05-06 10:00', $this->world->item('One', ItemState::Scheduled, '2026-05-06 09:00'));
        $item = $this->world->item('Two', ItemState::Scheduled, '2026-05-06 11:00');
        $this->world->takeLog();
        $this->world->dispatcher->failure = new RuntimeException('A listener.');

        self::assertEquals(new RunReport(2), $this->world->publications->publishDue());
        self::assertSame([ItemStateChanged::class, BatchPublished::class, ItemStateChanged::class], array_map(get_class(...), $this->world->dispatcher->take()));
        self::assertSame(array_map(fn (string $event): array => ['A listener of the event {event} failed.', ['event' => $event, 'exception' => $this->world->dispatcher->failure]], [ItemStateChanged::class, BatchPublished::class, ItemStateChanged::class]), $this->world->takeLog());

        $this->world->entityManager->clear();
        self::assertSame([ItemState::Published, 0, 0], [$this->world->read($item->id)->state(), $this->world->read($item->id)->attempts(), $this->world->readBatch($batch->id)->attempts()]);
    }

    public function testAListenerOfAFailureThatFailsDoesNotStopTheRun(): void
    {
        $this->world->item('Bad', ItemState::Scheduled, '2026-05-06 10:00');
        $this->world->item('Good', ItemState::Scheduled, '2026-05-06 11:00');
        $this->world->publisher->before = static fn (PlannedItem $item): null => 'Bad' === $item->title ? throw new RuntimeException('Not today.') : null;
        $this->world->dispatcher->failure = new RuntimeException('A listener.');

        self::assertEquals(new RunReport(1, 1), $this->world->publications->publishDue());
    }

    public function testAnEventNeedsNeitherADispatcherNorALogger(): void
    {
        $this->world->dispatcher->failure = new RuntimeException('A listener.');
        new DispatchedEvents(logger: $this->world->logger())->send(new BatchPublished(new PublicationBatch('one', 'One', ['two'])));
        self::assertSame([], $this->world->takeLog());

        new DispatchedEvents($this->world->dispatcher)->send(new BatchPublished(new PublicationBatch('one', 'One', ['two'])));
        self::assertCount(1, $this->world->dispatcher->take());
    }

    /**
     * A flush that fails closes the entity manager: the failure is counted, and the rest waits.
     */
    public function testAClosedEntityManagerStopsTheRun(): void
    {
        $bad = $this->world->item('Bad', ItemState::Scheduled, '2026-05-06 10:00');
        $this->world->item('Good', ItemState::Scheduled, '2026-05-06 11:00');
        $manager = $this->world->entityManager;
        $this->world->publisher->before = static function () use ($manager, $bad): void {
            // The identifier is taken: the row is refused at the flush.
            $manager->persist(new EditorialBatch('0197a000-0000-7000-8000-000000000001', 'One', null));
            $manager->flush();
            $manager->getConnection()->executeStatement('CREATE UNIQUE INDEX once ON phil_editorial_batch (title)');
            $manager->persist(new EditorialBatch($bad->id, 'One', null));
        };

        $command = $this->command();
        self::assertSame(1, $command->execute([]));
        self::assertStringContainsString('0 published, 1 failed.', $command->getDisplay());
        self::assertStringContainsString('A failure closed the entity manager: the rest waits for the next run.', $command->getDisplay());
        self::assertSame([1, 0], array_map(World::number(...), $manager->getConnection()->fetchFirstColumn('SELECT attempts FROM phil_editorial_item ORDER BY publish_at')));
        self::assertInstanceOf(UniqueConstraintViolationException::class, $this->world->logged[0][1]['exception'] ?? null);
    }

    public function testTheCommand(): void
    {
        $this->world->item('One', ItemState::Scheduled, '2026-05-06 10:00');
        $this->world->item('Two', ItemState::Scheduled, '2026-05-06 10:00');

        self::assertSame(100, $this->registered($this->world->publications)->getDefinition()->getOption('limit')->getDefault());
        $command = $this->command();
        self::assertSame(0, $command->execute(['--limit' => '1']));
        self::assertSame("1 published, 0 failed.\n", $command->getDisplay(true));
        self::assertSame(0, $command->execute([]));
        self::assertSame("1 published, 0 failed.\n", $command->getDisplay(true));
    }

    /**
     * Without a publisher, the calendar records what people publish, and nothing goes out alone.
     */
    public function testWithoutAPublisher(): void
    {
        $item = $this->world->item('One', ItemState::Scheduled, '2026-05-06 10:00');
        $publications = new Publications($this->world->calendar, $this->world->clock);
        self::assertSame([false, true], [$publications->isAutomatic(), $this->world->publications->isAutomatic()]);
        self::assertSame([false, true], [$publications->isSpent(2), $publications->isSpent(3)]);
        self::assertEquals(new RunReport(), $publications->publishDue());

        $command = new CommandTester($this->registered($publications));
        self::assertSame(0, $command->execute([]));
        self::assertStringContainsString('No publisher is configured (phil_editorial_calendar.publisher): nothing goes out alone.', (string) preg_replace('/\s+/', ' ', $command->getDisplay()));
        self::assertStringNotContainsString('published,', $command->getDisplay());

        $publications->publishItem($item->id, $item->revision());
        $batch = $this->world->batch('Batch', null, $this->world->item('Two', ItemState::Ready));
        $publications->publishBatch($batch->id, $batch->revision());
        self::assertSame([ItemState::Published, ['Two' => 'published']], [$this->world->read($item->id)->state(), $this->world->states($batch->id)]);
    }

    private function publishItem(string $id, int $revision): null
    {
        $this->world->publications->publishItem($id, $revision);

        return null;
    }

    private function publishBatch(string $id, int $revision): null
    {
        $this->world->publications->publishBatch($id, $revision);

        return null;
    }

    private function command(): CommandTester
    {
        return new CommandTester($this->registered($this->world->publications));
    }

    private function registered(Publications $publications): Command
    {
        $application = new Application();
        $application->addCommand(new PublishCommand($publications));

        return $application->find(PublishCommand::NAME);
    }
}
