<?php

declare(strict_types=1);

namespace Phil\VirtualQueue\Tests\Unit;

use DateTimeImmutable;
use Phil\VirtualQueue\Estimate;
use Phil\VirtualQueue\EstimateBasis;
use Phil\VirtualQueue\Exception\InvalidInput;
use Phil\VirtualQueue\Exception\InvalidTransition;
use Phil\VirtualQueue\Exception\JoinRefused;
use Phil\VirtualQueue\Line;
use Phil\VirtualQueue\QueuePolicy;
use Phil\VirtualQueue\Refusal;
use Phil\VirtualQueue\Ticket;
use Phil\VirtualQueue\TicketStatus;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(Line::class)]
#[CoversClass(Estimate::class)]
#[CoversClass(EstimateBasis::class)]
#[CoversClass(Refusal::class)]
#[CoversClass(JoinRefused::class)]
#[CoversClass(InvalidTransition::class)]
final class LineTest extends TestCase
{
    public function testVisitorsJoinInOrder(): void
    {
        $line = new Line();

        self::assertTrue($line->isOpen());
        self::assertSame(0, $line->version());
        self::assertSame(1, $line->openGroup());
        self::assertSame([], $line->tickets());

        $first = $line->join('a', 2, self::moment(100.7));
        $second = $line->join('b', 1, self::moment(110));

        self::assertSame([1, 2, 'a', TicketStatus::Waiting, null], [$first->number, $first->partySize, $first->id, $first->status, $first->group]);
        self::assertSame(0, $first->requeues);
        self::assertSame(100, $first->joinedAt->getTimestamp());
        self::assertSame('+00:00', $first->joinedAt->format('P'));
        self::assertSame(2, $second->number);
        self::assertSame(['a', 'b'], self::ids($line->tickets()));
        self::assertSame($second, $line->ticket('b'));
        self::assertTrue($line->has('a'));
        self::assertFalse($line->has('c'));
        self::assertSame(2, $line->version());
        self::assertSame(3, $line->waitingPeople());
        self::assertSame(1, $line->position('a'));
        self::assertSame(2, $line->position('b'));
    }

    public function testTheRefusals(): void
    {
        $line = new Line(new QueuePolicy(capacity: 2, maxPartySize: 4, reminderPositions: 2));
        $line->join('a', 4, self::moment(0));

        self::assertRefused(Refusal::PartySize, static fn (): Ticket => $line->join('b', 5, self::moment(0)));
        self::assertRefused(Refusal::PartySize, static fn (): Ticket => $line->join('b', 0, self::moment(0)));
        self::assertRefused(Refusal::Duplicate, static fn (): Ticket => $line->join('a', 1, self::moment(0)));

        $line->join('b', 1, self::moment(0));

        self::assertRefused(Refusal::Full, static fn (): Ticket => $line->join('c', 1, self::moment(0)));

        $line->close();

        self::assertRefused(Refusal::Closed, static fn (): Ticket => $line->join('c', 1, self::moment(0)));
        self::assertCount(2, $line->tickets());

        try {
            new Line()->join('', 1, self::moment(0));
            self::fail('An empty identifier is refused.');
        } catch (InvalidInput) {
        }
    }

    public function testTheFirstChecksComeFirst(): void
    {
        $line = new Line(new QueuePolicy(capacity: 1, reminderPositions: 0));
        $line->join('a', 1, self::moment(0));

        self::assertRefused(Refusal::Full, static fn (): Ticket => $line->join('a', 99, self::moment(0)));

        $line = new Line();
        $line->join('a', 1, self::moment(0));

        self::assertRefused(Refusal::PartySize, static fn (): Ticket => $line->join('a', 99, self::moment(0)));
        self::assertSame('The line refuses the ticket: party_size.', self::refusal(static fn (): Ticket => $line->join('a', 99, self::moment(0)))->getMessage());
    }

    public function testOpenAndClose(): void
    {
        $line = new Line();
        $line->open();

        self::assertSame(0, $line->version());

        $line->close();
        $line->close();

        self::assertFalse($line->isOpen());
        self::assertSame(1, $line->version());

        $line->open();
        $line->open();

        self::assertTrue($line->isOpen());
        self::assertSame(2, $line->version());
        self::assertSame('a', $line->join('a', 1, self::moment(0))->id);
    }

    public function testCallingTheNextParties(): void
    {
        $line = self::line([2, 3, 1, 2], new QueuePolicy(returnWindow: 300));

        $called = $line->callNext(5, self::moment(1_000));

        self::assertSame(['t1', 't2'], self::ids($called));
        self::assertSame(TicketStatus::Called, $line->ticket('t1')->status);
        self::assertSame(1_000, $line->ticket('t2')->calledAt?->getTimestamp());
        self::assertSame(1_300, $line->ticket('t2')->returnBy?->getTimestamp());
        self::assertSame(1, $line->position('t3'));
        self::assertNull($line->position('t1'));
        self::assertSame(3, $line->waitingPeople());
        self::assertSame(['t1', 't2'], self::ids($line->withStatus(TicketStatus::Called)));
        self::assertSame(['t3', 't4'], self::ids($line->withStatus(TicketStatus::Waiting)));

        $version = $line->version();

        self::assertSame(['t3'], self::ids($line->callNext(1, self::moment(1_010))));
        self::assertSame($version + 1, $line->version());
        self::assertSame(['t4'], self::ids($line->callNext(9, self::moment(1_020))));
        self::assertSame([], $line->callNext(9, self::moment(1_030)));
        self::assertSame($version + 2, $line->version());
    }

    public function testALargerPartyStopsTheCallUnlessGapsAreFilled(): void
    {
        $line = self::line([2, 4, 1, 1, 3]);

        self::assertSame(['t1'], self::ids($line->callNext(3, self::moment(0))));
        self::assertSame([], $line->callNext(3, self::moment(0)));
        self::assertSame(['t3', 't4'], self::ids($line->callNext(3, self::moment(0), true)));
        self::assertSame(['t2'], self::ids($line->callNext(4, self::moment(0), true)));
        self::assertSame(['t5'], self::ids($line->callNext(3, self::moment(0), true)));
    }

    public function testFillingGapsStopsWhenTheSeatsAreTaken(): void
    {
        $line = self::line([5, 1, 1, 1]);

        self::assertSame(['t2', 't3'], self::ids($line->callNext(2, self::moment(0), true)));
        self::assertSame(TicketStatus::Waiting, $line->ticket('t4')->status);
    }

    public function testACallHasSeats(): void
    {
        $line = self::line([1]);

        $this->expectExceptionObject(InvalidInput::because('A call has at least one seat.'));
        $line->callNext(0, self::moment(0));
    }

    public function testBoardingGroups(): void
    {
        $line = self::line([1, 1, 1, 1, 1], new QueuePolicy(capacity: 5, reminderPositions: 5, groupSize: 2));

        self::assertSame([1, 1, 2, 2, 3], array_map(static fn (Ticket $ticket): ?int => $ticket->group, $line->tickets()));
        self::assertSame(['t1', 't2'], self::ids($line->callNext(10, self::moment(0))));
        self::assertSame([], $line->callNext(10, self::moment(0), true));
        self::assertSame([], $line->dueReminders(self::moment(0)));

        $version = $line->version();

        self::assertSame(2, $line->openNextGroup());
        self::assertSame(2, $line->openGroup());
        self::assertSame($version + 1, $line->version());
        self::assertSame(['t3'], self::ids($line->callNext(1, self::moment(0))));
        self::assertSame(['t4'], self::ids($line->callNext(10, self::moment(0))));
        self::assertSame(3, $line->openNextGroup());
        self::assertSame(['t5'], self::ids($line->callNext(10, self::moment(0))));

        try {
            $line->openNextGroup();
            self::fail('The last group is open.');
        } catch (InvalidTransition $invalidTransition) {
            self::assertSame('The line has no group left to open.', $invalidTransition->getMessage());
            self::assertNull($invalidTransition->status);
            self::assertSame(3, $line->openGroup());
        }
    }

    public function testALineWithoutGroupsOpensNone(): void
    {
        $this->expectExceptionObject(InvalidTransition::because('The line has no group left to open.'));
        new Line(new QueuePolicy(capacity: 5000))->openNextGroup();
    }

    public function testCallingOneTicketOutOfTurn(): void
    {
        $line = self::line([1, 1, 1], new QueuePolicy(capacity: 3, groupSize: 1));

        $called = $line->call('t3', self::moment(50));

        self::assertSame(TicketStatus::Called, $called->status);
        self::assertSame(650, $called->returnBy?->getTimestamp());
        self::assertSame($called, $line->ticket('t3'));
        self::assertSame(['t1'], self::ids($line->callNext(5, self::moment(60))));

        $exception = self::transition(static fn (): Ticket => $line->call('t3', self::moment(70)));

        self::assertSame('The ticket "t3" is called.', $exception->getMessage());
        self::assertSame(TicketStatus::Called, $exception->status);
    }

    public function testServingAndLeaving(): void
    {
        $line = self::line([1, 1, 1, 1]);
        $line->callNext(1, self::moment(100));

        $served = $line->serve('t1', self::moment(200));

        self::assertSame(TicketStatus::Served, $served->status);
        self::assertSame(200, $served->endedAt?->getTimestamp());
        self::assertSame(100, $served->calledAt?->getTimestamp());
        self::assertSame(TicketStatus::Served, $line->serve('t2', self::moment(210))->status);
        self::assertNull($line->ticket('t2')->calledAt);
        self::assertSame(TicketStatus::Left, $line->leave('t3', self::moment(220))->status);
        self::assertSame(220, $line->ticket('t3')->endedAt?->getTimestamp());

        $line->call('t4', self::moment(230));

        self::assertSame(TicketStatus::Left, $line->leave('t4', self::moment(240))->status);
        self::assertSame(230, $line->ticket('t4')->calledAt?->getTimestamp());

        foreach ([static fn (): Ticket => $line->serve('t1', self::moment(300)), static fn (): Ticket => $line->leave('t1', self::moment(300))] as $step) {
            $exception = self::transition($step);

            self::assertSame('The ticket "t1" is served.', $exception->getMessage());
            self::assertSame(TicketStatus::Served, $exception->status);
        }

        $this->expectExceptionObject(InvalidInput::because('The line has no ticket "nope".'));
        $line->serve('nope', self::moment(300));
    }

    public function testAClockBehindKeepsTheTimesInOrder(): void
    {
        $line = new Line();
        $line->join('a', 1, self::moment(1_000));

        $called = $line->call('a', self::moment(990));

        self::assertSame(1_000, $called->calledAt?->getTimestamp());
        self::assertSame(1_000, $line->serve('a', self::moment(5))->endedAt?->getTimestamp());

        $line->join('b', 1, self::moment(2_000));
        $line->callNext(1, self::moment(1_500));

        self::assertSame(2_000, $line->ticket('b')->calledAt?->getTimestamp());
        self::assertSame(2_000, $line->leave('b', self::moment(1_999))->endedAt?->getTimestamp());
        self::assertSame(2_001, $line->join('c', 1, self::moment(2_001))->joinedAt->getTimestamp());
    }

    public function testExpiringAndRequeuing(): void
    {
        $line = self::line([1, 1, 1], new QueuePolicy(returnWindow: 60, maxRequeues: 1));
        $line->callNext(2, self::moment(1_000));

        self::assertSame([], $line->expire(self::moment(1_060)));
        self::assertSame([], $line->expire(self::moment(1_060.9)));
        self::assertSame(TicketStatus::Called, $line->ticket('t1')->status);

        $line->serve('t2', self::moment(1_030));
        $version = $line->version();
        $missed = $line->expire(self::moment(1_061));

        self::assertSame(['t1'], self::ids($missed));
        self::assertSame(TicketStatus::Missed, $line->ticket('t1')->status);
        self::assertSame(1_061, $line->ticket('t1')->endedAt?->getTimestamp());
        self::assertSame($version + 1, $line->version());
        self::assertSame([], $line->expire(self::moment(5_000)));

        $back = $line->requeue('t1');

        self::assertSame(TicketStatus::Waiting, $back->status);
        self::assertSame(1, $back->requeues);
        self::assertSame(1, $line->position('t1'));
        self::assertSame(2, $line->position('t3'));
        self::assertSame(['t1'], self::ids($line->callNext(1, self::moment(2_000))));

        $line->expire(self::moment(2_061));
        $exception = self::transition(static fn (): Ticket => $line->requeue('t1'));

        self::assertSame('The ticket "t1" came back 1 times, as many as the policy allows.', $exception->getMessage());
        self::assertSame(TicketStatus::Missed->value, $exception->status?->value);
        self::assertSame('The ticket "t3" is waiting.', self::transition(static fn (): Ticket => $line->requeue('t3'))->getMessage());
    }

    public function testNoRequeueWhenThePolicyAllowsNone(): void
    {
        $line = self::line([1], new QueuePolicy(returnWindow: 60, maxRequeues: 0));
        $line->callNext(1, self::moment(0));
        $line->expire(self::moment(61));

        $this->expectException(InvalidTransition::class);
        $line->requeue('t1');
    }

    public function testTheEstimateUsesTheServiceTimeUntilThePaceIsMeasured(): void
    {
        $line = self::line([1, 1, 1, 1, 1, 1], new QueuePolicy(serviceSeconds: 90, throughputWindow: 600, minSamples: 2));

        $estimate = $line->estimate('t4', self::moment(1_000));

        self::assertSame(3, $estimate->partiesAhead);
        self::assertSame(270, $estimate->seconds);
        self::assertSame(5, $estimate->minutes());
        self::assertSame(EstimateBasis::Configured, $estimate->basis);
        self::assertSame(0, $line->estimate('t1', self::moment(1_000))->seconds);

        $line->serve('t1', self::moment(1_000));

        self::assertSame(EstimateBasis::Configured, $line->estimate('t4', self::moment(1_000))->basis);

        $line->call('t2', self::moment(1_100));
        $line->serve('t2', self::moment(1_100));

        // Two parties served since 1,000: 300 seconds for 2, 150 each; t3 is ahead of t4, the called ones are not.
        $estimate = $line->estimate('t4', self::moment(1_300));

        self::assertSame(EstimateBasis::Measured, $estimate->basis);
        self::assertSame(1, $estimate->partiesAhead);
        self::assertSame(150, $estimate->seconds);
        self::assertSame(3, $line->estimate('t6', self::moment(1_300))->partiesAhead);
        self::assertSame(450, $line->estimate('t6', self::moment(1_300))->seconds);
    }

    public function testExpireReturnsEveryMissedTicket(): void
    {
        $line = self::line([1, 1, 1], new QueuePolicy(returnWindow: 60));
        $line->callNext(2, self::moment(0));

        self::assertSame(['t1', 't2'], self::ids($line->expire(self::moment(62))));
    }

    public function testAPartyServedAtNowCountsInThePace(): void
    {
        $line = self::line([1, 1, 1], new QueuePolicy(serviceSeconds: 45, minSamples: 1));
        $line->serve('t1', self::moment(1_000));

        self::assertSame([EstimateBasis::Measured, 0], self::basisAndSeconds($line->estimate('t3', self::moment(1_000))));
    }

    public function testTheWaitIsRoundedUp(): void
    {
        $line = self::line([1, 1, 1, 1, 1], new QueuePolicy(minSamples: 3));
        $line->serve('t1', self::moment(1_000));
        $line->serve('t2', self::moment(1_100));
        $line->serve('t3', self::moment(1_200));

        // 301 seconds for 3 parties: 100.33 each, one party ahead of t5, rounded up.
        self::assertSame([EstimateBasis::Measured, 101], self::basisAndSeconds($line->estimate('t5', self::moment(1_301))));
    }

    public function testThePaceIsMeasuredWithinTheWindowOnly(): void
    {
        $line = self::line([1, 1, 1, 1, 1], new QueuePolicy(serviceSeconds: 45, throughputWindow: 600, minSamples: 2));
        $line->serve('t1', self::moment(1_000));
        $line->serve('t2', self::moment(1_400));
        $line->serve('t3', self::moment(1_500));

        // At 1,600 the window starts after 1,000: two parties since 1,400, 100 seconds each.
        self::assertSame([EstimateBasis::Measured, 100], self::basisAndSeconds($line->estimate('t5', self::moment(1_600))));
        // At 1,599 the window starts at 999: three parties since 1,000, 199.67 seconds each, rounded up.
        self::assertSame([EstimateBasis::Measured, 200], self::basisAndSeconds($line->estimate('t5', self::moment(1_599))));
        // At 2,000 the window starts at 1,400, which it leaves out: one party, too few.
        self::assertSame([EstimateBasis::Configured, 45], self::basisAndSeconds($line->estimate('t5', self::moment(2_000))));
        // A party served after now is not counted: at 1,450 only t1 and t2 count, 225 seconds each.
        self::assertSame([EstimateBasis::Measured, 225], self::basisAndSeconds($line->estimate('t5', self::moment(1_450))));
        // Parties that left are not served.
        $line->leave('t4', self::moment(1_550));
        self::assertSame(0, $line->estimate('t5', self::moment(1_600))->partiesAhead);
        self::assertSame([EstimateBasis::Measured, 0], self::basisAndSeconds($line->estimate('t5', self::moment(1_600))));
    }

    public function testAnEstimateIsForAWaitingTicket(): void
    {
        $line = self::line([1]);
        $line->serve('t1', self::moment(0));

        $this->expectExceptionObject(InvalidTransition::because('The ticket "t1" is served.'));
        $line->estimate('t1', self::moment(0));
    }

    public function testMinutesRoundUp(): void
    {
        self::assertSame(0, new Estimate(0, 0, EstimateBasis::Configured)->minutes());
        self::assertSame(1, new Estimate(0, 1, EstimateBasis::Configured)->minutes());
        self::assertSame(1, new Estimate(0, 60, EstimateBasis::Configured)->minutes());
        self::assertSame(2, new Estimate(0, 61, EstimateBasis::Configured)->minutes());
    }

    public function testRemindersByPosition(): void
    {
        $line = self::line([1, 1, 1, 1, 1], new QueuePolicy(reminderSeconds: 0, reminderPositions: 2));

        self::assertSame(['t1', 't2'], self::ids($line->dueReminders(self::moment(0))));

        $version = $line->version();
        $reminded = $line->markReminded('t1');

        self::assertTrue($reminded->reminded);
        self::assertTrue($line->ticket('t1')->reminded);
        self::assertSame($version + 1, $line->version());
        self::assertSame(['t2'], self::ids($line->dueReminders(self::moment(0))));

        $line->callNext(1, self::moment(0));
        $line->markReminded('t2');

        self::assertSame(['t3'], self::ids($line->dueReminders(self::moment(0))));
        self::assertSame('The ticket "t1" is called.', self::transition(static fn (): Ticket => $line->markReminded('t1'))->getMessage());
    }

    public function testRemindersByEstimatedWait(): void
    {
        $line = self::line([1, 1, 1, 1, 1], new QueuePolicy(serviceSeconds: 120, reminderSeconds: 240, reminderPositions: 0));

        // Waits of 0, 120, 240, 360 and 480 seconds.
        self::assertSame(['t1', 't2', 't3'], self::ids($line->dueReminders(self::moment(0))));
        self::assertSame([], new Line(new QueuePolicy(reminderSeconds: 0, reminderPositions: 0))->dueReminders(self::moment(0)));

        $silent = self::line([1, 1], new QueuePolicy(reminderSeconds: 0, reminderPositions: 0));

        self::assertSame([], $silent->dueReminders(self::moment(0)));
    }

    public function testRemindersFollowTheMeasuredPace(): void
    {
        $line = self::line([1, 1, 1, 1, 1, 1], new QueuePolicy(serviceSeconds: 600, minSamples: 2, reminderSeconds: 100, reminderPositions: 0));
        $line->serve('t1', self::moment(950));
        $line->serve('t2', self::moment(1_000));

        // 50 seconds a party at 1,050: waits of 0, 50, 100, 150.
        self::assertSame(['t3', 't4', 't5'], self::ids($line->dueReminders(self::moment(1_050))));
    }

    public function testRemindersWaitForTheGroup(): void
    {
        $line = self::line([1, 1, 1], new QueuePolicy(capacity: 3, reminderPositions: 3, groupSize: 2));

        self::assertSame(['t1', 't2'], self::ids($line->dueReminders(self::moment(0))));

        $line->openNextGroup();

        self::assertSame(['t1', 't2', 't3'], self::ids($line->dueReminders(self::moment(0))));
    }

    public function testRestore(): void
    {
        $policy = new QueuePolicy(capacity: 4, maxPartySize: 3, reminderPositions: 0, groupSize: 2);
        $tickets = [
            new Ticket('a', 1, 3, 1, TicketStatus::Served, self::moment(0), endedAt: self::moment(5)),
            new Ticket('b', 2, 1, 1, TicketStatus::Waiting, self::moment(1), requeues: 1),
            new Ticket('c', 3, 2, 2, TicketStatus::Waiting, self::moment(2)),
        ];

        $line = Line::restore($policy, $tickets, false, 2, 7);

        self::assertSame($tickets, $line->tickets());
        self::assertFalse($line->isOpen());
        self::assertSame(2, $line->openGroup());
        self::assertSame(7, $line->version());
        self::assertSame($policy, $line->policy);
        self::assertSame(1, $line->position('b'));

        $line->open();

        self::assertSame(4, $line->join('d', 1, self::moment(10))->number);
        self::assertSame(2, $line->ticket('d')->group);

        $restored = Line::restore($policy, []);

        self::assertTrue($restored->isOpen());
        self::assertSame(1, $restored->openGroup());
        self::assertSame(0, $restored->version());
        self::assertSame(2, Line::restore($policy, [], true, 2)->openGroup());
        self::assertSame(0, Line::restore($policy, [], true, 1, 0)->version());
    }

    public function testRestoreRefusesTicketsThatDoNotFit(): void
    {
        $policy = new QueuePolicy(capacity: 2, maxPartySize: 3, maxRequeues: 1, reminderPositions: 0);
        $at = self::moment(0);
        $cases = [
            'The line holds at most 2 tickets.' => [new Ticket('a', 1, 1, null, TicketStatus::Waiting, $at), new Ticket('b', 2, 1, null, TicketStatus::Waiting, $at), new Ticket('c', 3, 1, null, TicketStatus::Waiting, $at)],
            'The ticket "a" is not at the place of its number 2.' => [new Ticket('a', 2, 1, null, TicketStatus::Waiting, $at)],
            'The ticket "b" is not at the place of its number 1.' => [new Ticket('a', 1, 1, null, TicketStatus::Waiting, $at), new Ticket('b', 1, 1, null, TicketStatus::Waiting, $at)],
            'The ticket "g" is not in the group of its number 1.' => [new Ticket('g', 1, 1, 1, TicketStatus::Waiting, $at)],
            'The ticket "p" has a larger party, more requeues or more steps back than the policy allows.' => [new Ticket('p', 1, 4, null, TicketStatus::Waiting, $at)],
            'The ticket "r" has a larger party, more requeues or more steps back than the policy allows.' => [new Ticket('r', 1, 3, null, TicketStatus::Waiting, $at, requeues: 2)],
            'The ticket "a" is in the line twice.' => [new Ticket('a', 1, 1, null, TicketStatus::Waiting, $at), new Ticket('a', 2, 1, null, TicketStatus::Waiting, $at)],
        ];

        foreach ($cases as $message => $tickets) {
            try {
                Line::restore($policy, $tickets);
                self::fail($message);
            } catch (InvalidInput $exception) {
                self::assertSame($message, $exception->getMessage());
            }
        }

        self::assertCount(2, Line::restore($policy, [new Ticket('a', 1, 3, null, TicketStatus::Waiting, $at, requeues: 1), new Ticket('b', 2, 1, null, TicketStatus::Waiting, $at)])->tickets());
    }

    public function testRestoreRefusesAStateThatDoesNotHoldTogether(): void
    {
        $groups = new QueuePolicy(capacity: 4, reminderPositions: 0, groupSize: 2);

        foreach ([[$groups, 0, 0], [$groups, 3, 0], [new QueuePolicy(), 2, 0], [$groups, 1, -1]] as [$policy, $openGroup, $version]) {
            try {
                Line::restore($policy, [], true, $openGroup, $version);
                self::fail('The state is refused.');
            } catch (InvalidInput $exception) {
                self::assertSame(\sprintf('The open group is from 1 to %d and the version is not negative.', $policy->lastGroup()), $exception->getMessage());
            }
        }
    }

    public function testTheTicketsAreAList(): void
    {
        $line = self::line([1, 1]);
        $line->serve('t1', self::moment(0));

        self::assertSame([0, 1], array_keys($line->tickets()));
        self::assertSame([0], array_keys($line->withStatus(TicketStatus::Waiting)));
        self::assertSame([0], array_keys($line->withStatus(TicketStatus::Served)));
        self::assertSame([], $line->withStatus(TicketStatus::Left));
    }

    /**
     * @param list<int> $parties
     */
    private static function line(array $parties, QueuePolicy $policy = new QueuePolicy()): Line
    {
        $line = new Line($policy);

        foreach ($parties as $index => $size) {
            $line->join('t'.($index + 1), $size, self::moment($index));
        }

        return $line;
    }

    private static function moment(float $timestamp): DateTimeImmutable
    {
        return new DateTimeImmutable('@'.$timestamp);
    }

    /**
     * @param list<Ticket> $tickets
     *
     * @return list<string>
     */
    private static function ids(array $tickets): array
    {
        return array_map(static fn (Ticket $ticket): string => $ticket->id, $tickets);
    }

    /**
     * @return array{EstimateBasis, int}
     */
    private static function basisAndSeconds(Estimate $estimate): array
    {
        return [$estimate->basis, $estimate->seconds];
    }

    private static function assertRefused(Refusal $reason, callable $join): void
    {
        self::assertSame($reason, self::refusal($join)->reason);
    }

    private static function refusal(callable $join): JoinRefused
    {
        try {
            $join();
        } catch (JoinRefused $joinRefused) {
            return $joinRefused;
        }

        self::fail('The line refuses the ticket.');
    }

    private static function transition(callable $step): InvalidTransition
    {
        try {
            $step();
        } catch (InvalidTransition $invalidTransition) {
            return $invalidTransition;
        }

        self::fail('The step is refused.');
    }
}
