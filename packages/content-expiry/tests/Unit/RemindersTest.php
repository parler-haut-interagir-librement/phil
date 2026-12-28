<?php

declare(strict_types=1);

namespace Phil\ContentExpiry\Tests\Unit;

use Override;
use Phil\ContentExpiry\Event\ReviewReminder;
use Phil\ContentExpiry\Exception\InvalidExpiry;
use Phil\ContentExpiry\Record\ExpiryRecord;
use Phil\ContentExpiry\Record\ReminderStage;
use Phil\ContentExpiry\ReminderReport;
use Phil\ContentExpiry\Reminders;
use Phil\ContentExpiry\Rule\ExpiryRule;
use Phil\ContentExpiry\Tests\Unit\Fixture\World;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Psr\EventDispatcher\EventDispatcherInterface;
use RuntimeException;

#[CoversClass(Reminders::class)]
#[CoversClass(ReminderReport::class)]
final class RemindersTest extends TestCase
{
    public function testAReviewerIsRemindedTwiceAndNoMore(): void
    {
        $world = new World(new ExpiryRule('page', reviewEveryDays: 10, remindDaysBefore: 2));
        $world->reviews->assign('ada', $page = $world->online(), 'bob');

        $due = World::at('2027-03-11 12:00:00');

        self::assertEquals(new ReminderReport(0, 0), $world->reminders->run());
        $world->clock->modify('2027-03-09 12:00:00');
        self::assertEquals(new ReminderReport(1, 0), $world->reminders->run());
        self::assertEquals(new ReminderReport(0, 0), $world->reminders->run());
        self::assertEquals([new ReviewReminder($page, 'bob', $due, false)], $world->announced->flush());

        $world->clock->modify('2027-03-11 12:00:00');
        self::assertEquals(new ReminderReport(1, 0), $world->reminders->run());
        self::assertEquals(new ReminderReport(0, 0), $world->reminders->run());
        self::assertEquals([new ReviewReminder($page, 'bob', $due, true)], $world->announced->flush());

        // Verified again: both start over.
        $world->reviews->verify('ada', $page, 1);
        $world->clock->modify('+8 days');
        self::assertSame(1, $world->reminders->run()->sent);
    }

    public function testALateRunSendsTheLastReminderOnly(): void
    {
        $world = new World(new ExpiryRule('page', reviewEveryDays: 10));
        $world->planner->track($page = $world->online());
        $world->clock->modify('+30 days');

        self::assertSame(1, $world->reminders->run()->sent);
        self::assertSame(0, $world->reminders->run()->sent);
        self::assertEquals([new ReviewReminder($page, null, World::at('2027-03-11 12:00:00'), true)], $world->announced->events);
    }

    /**
     * The mail server is down: the reminder is due again, and the next one is still sent.
     */
    public function testAReminderThatFailsIsDueAgain(): void
    {
        $world = new World();

        foreach (['en', 'fr'] as $locale) {
            $world->store->save(new ExpiryRecord($world->online($locale), remindAt: World::at('2027-02-01'), nextReviewAt: World::at('2027-03-02')));
        }

        $world->announced->fails = true;
        self::assertEquals(new ReminderReport(0, 2), $world->reminders->run());
        self::assertSame(ReminderStage::None, $world->record()?->reminded);
        self::assertCount(2, $world->announced->flush());
        [$level, $message, $context] = $world->logged->lines[0];
        self::assertSame(['error', 'A review reminder was not sent.', 'page:1', 'en'], [$level, $message, $context['content'] ?? null, $context['locale'] ?? null]);
        self::assertInstanceOf(RuntimeException::class, $context['exception'] ?? null);

        $silent = new Reminders($world->store, $world->site, $world->clock, $world->announced);
        self::assertSame(2, $silent->run()->failed);

        $world->announced->fails = false;
        self::assertEquals(new ReminderReport(2, 0), $world->reminders->run());
    }

    public function testAContentVerifiedWhileItsReminderFailedIsLeftVerified(): void
    {
        $world = new World(new ExpiryRule('page', reviewEveryDays: 10));
        $page = $world->online();
        $world->store->save(new ExpiryRecord($page, remindAt: World::at('2027-02-01'), nextReviewAt: World::at('2027-03-02')));
        $events = new readonly class($world) implements EventDispatcherInterface {
            public function __construct(private World $world)
            {
            }

            #[Override]
            public function dispatch(object $event): never
            {
                $this->world->reviews->verify('ada', World::page(), 1);

                throw new RuntimeException('Too late.');
            }
        };

        self::assertEquals(new ReminderReport(0, 1), new Reminders($world->store, $world->site, $world->clock, $events)->run());
        self::assertSame('ada', $world->record()?->verifiedBy);
    }

    public function testAnotherRunTakesAReminderOnce(): void
    {
        $world = new World();

        foreach (['en', 'fr'] as $locale) {
            $world->store->save(new ExpiryRecord($world->online($locale), remindAt: World::at('2027-02-01'), nextReviewAt: World::at('2027-03-02')));
        }

        $world->site->meanwhile = static fn (): ReminderReport => $world->reminders->run(1);

        self::assertEquals(new ReminderReport(1, 0), $world->reminders->run());
        self::assertSame(['en', 'fr'], array_map(static fn (object $event): string => $event instanceof ReviewReminder ? $event->publication->locale->value : '', $world->announced->events));
    }

    /**
     * Nobody can verify what is offline: its delay waits for its publication.
     */
    public function testAContentOfflineIsNotRemindedOf(): void
    {
        $world = new World();
        $dates = ['remindAt' => World::at('2027-02-01'), 'nextReviewAt' => World::at('2027-02-02')];
        $world->store->save(new ExpiryRecord($world->draft(), ...$dates));
        $world->store->save(new ExpiryRecord(World::page('en', 'gone'), ...$dates));
        $world->store->save(new ExpiryRecord($world->online('fr'), ...$dates));

        self::assertEquals(new ReminderReport(1, 0), $world->reminders->run());
        self::assertSame([null, null, null], $world->delays());
        self::assertEquals(new ReminderReport(0, 0), $world->reminders->run());
    }

    public function testARunSendsAtMostSoMany(): void
    {
        $world = new World();

        foreach (range(1, 101) as $id) {
            $world->store->save(new ExpiryRecord($world->online(id: (string) $id), remindAt: World::at('2027-02-01'), nextReviewAt: World::at('2027-03-02')));
        }

        // A reminder without its end is none.
        $world->store->save(new ExpiryRecord($world->online(id: 'odd'), remindAt: World::at('2027-01-01')));

        self::assertSame(2, $world->reminders->run(3)->sent);
        self::assertSame(98, $world->reminders->run(99)->sent);
        self::assertSame(1, $world->reminders->run()->sent);
    }

    public function testAHundredAreSentByDefault(): void
    {
        $world = new World();

        foreach (range(1, 101) as $id) {
            $world->store->save(new ExpiryRecord($world->online(id: (string) $id), remindAt: World::at('2027-02-01'), nextReviewAt: World::at('2027-03-02')));
        }

        self::assertSame(100, $world->reminders->run()->sent);
    }

    /**
     * Its reviewer is gone for good: five runs, then no more, until the content lapses, which has its own reminder.
     */
    public function testAReminderThatAlwaysFailsIsGivenUp(): void
    {
        $world = new World(new ExpiryRule('page', reviewEveryDays: 10));
        $world->store->save(new ExpiryRecord($page = $world->online(), reviewer: 'bob', remindAt: World::at('2027-02-01'), nextReviewAt: World::at('2027-04-01')));
        $world->announced->fails = true;

        foreach ([1, 2, 3, 4] as $failures) {
            self::assertEquals(new ReminderReport(0, 1), $world->reminders->run());
            self::assertSame([ReminderStage::None, $failures, null], [$world->record()?->reminded, $world->record()?->reminderFailures, $world->record()?->reminderGivenUpAt]);
        }

        self::assertEquals(new ReminderReport(0, 1, 1), $world->reminders->run());
        self::assertSame('A review reminder was given up on.', $world->logged->lines[4][1]);
        self::assertSame([ReminderStage::Soon, 0], [$world->record()?->reminded, $world->record()?->reminderFailures]);
        self::assertEquals(World::at('2027-03-01 12:00:00'), $world->record()?->reminderGivenUpAt);
        self::assertEquals(new ReminderReport(0, 0), $world->reminders->run());

        $world->clock->modify('2027-04-01 00:00:00');

        self::assertEquals(new ReminderReport(0, 1), $world->reminders->run());
        self::assertEquals(World::at('2027-03-01 12:00:00'), $world->record()?->reminderGivenUpAt, 'still said while the next one is tried');

        $world->announced->fails = false;

        self::assertEquals(new ReminderReport(1, 0), $world->reminders->run());
        self::assertSame([ReminderStage::Overdue, 0, null], [$world->record()?->reminded, $world->record()?->reminderFailures, $world->record()?->reminderGivenUpAt]);

        // Someone else answers for it: the reminder nobody received starts over.
        $world->store->save($world->store->find($page)?->reminderGivenUp(World::at('2027-04-01')) ?? new ExpiryRecord($page));
        $saved = $world->reviews->assign('ada', $page, 'eve');

        self::assertSame([ReminderStage::None, 0, null], [$saved->reminded, $saved->reminderFailures, $saved->reminderGivenUpAt]);
    }

    public function testEachReminderGivenUpIsCounted(): void
    {
        $world = new World();
        $world->announced->fails = true;

        foreach (['1' => 4, '2' => 4, '3' => 0] as $id => $failures) {
            $world->store->save(new ExpiryRecord($world->online(id: (string) $id), remindAt: World::at('2027-02-01'), nextReviewAt: World::at('2027-03-02'), reminderFailures: $failures));
        }

        self::assertEquals(new ReminderReport(0, 3, 2), $world->reminders->run());
    }

    public function testTheNumberOfAttemptsIsTheApplications(): void
    {
        $world = new World();
        $world->store->save(new ExpiryRecord($world->online(), remindAt: World::at('2027-02-01'), nextReviewAt: World::at('2027-03-02')));
        $world->announced->fails = true;

        self::assertSame(1, new Reminders($world->store, $world->site, $world->clock, $world->announced, maxAttempts: 1)->run()->givenUp);

        $this->expectException(InvalidExpiry::class);

        new Reminders($world->store, $world->site, $world->clock, $world->announced, maxAttempts: 0);
    }
}
