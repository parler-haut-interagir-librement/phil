<?php

declare(strict_types=1);

namespace Phil\VirtualQueue\Tests\Unit;

use DateTimeImmutable;
use Phil\VirtualQueue\Exception\InvalidInput;
use Phil\VirtualQueue\Exception\InvalidTransition;
use Phil\VirtualQueue\Line;
use Phil\VirtualQueue\LineCodec;
use Phil\VirtualQueue\QueuePolicy;
use Phil\VirtualQueue\Ticket;
use Phil\VirtualQueue\TicketStatus;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Random\Engine\Mt19937;
use Random\Randomizer;

#[CoversClass(Line::class)]
#[CoversClass(Ticket::class)]
final class LineStepBackTest extends TestCase
{
    public function testAWaitingTicketGoesBehindTheNextParties(): void
    {
        $line = $this->line(4);
        $line->markReminded('1');

        $version = $line->version();

        $ticket = $line->stepBack('1', 2, $this->moment(10));

        self::assertSame(['2', '3', '1', '4'], $this->ids($line->tickets()));
        self::assertSame($ticket, $line->ticket('1'));
        self::assertSame([1, 1, TicketStatus::Waiting, false], [$ticket->number, $ticket->stepsBack, $ticket->status, $ticket->reminded]);
        self::assertSame(3, $line->position('1'));
        self::assertSame(2, $line->estimate('1', $this->moment(10))->partiesAhead);
        self::assertSame($version + 1, $line->version());
        self::assertSame(['2', '3', '1'], $this->ids($line->callNext(3, $this->moment(20))));
    }

    public function testMorePlacesThanThereArePartiesGoesToTheEnd(): void
    {
        $line = $this->line(3);
        $line->stepBack('1', \PHP_INT_MAX, $this->moment(0));

        self::assertSame(['2', '3', '1'], $this->ids($line->tickets()));
        self::assertSame(4, $line->join('4', 1, $this->moment(0))->number);
        self::assertSame(3, $line->position('1'));
    }

    public function testOnlyWaitingPartiesCountAsPlaces(): void
    {
        $line = $this->line(5);
        $line->call('2', $this->moment(0));
        $line->leave('3', $this->moment(0));
        $line->stepBack('1', 1, $this->moment(0));

        self::assertSame(['2', '3', '4', '1', '5'], $this->ids($line->tickets()));
    }

    public function testACalledTicketWaitsAgainAndIsCalledWithANewWindow(): void
    {
        $line = $this->line(3);
        $line->callNext(1, $this->moment(0));

        $ticket = $line->stepBack('1', 1, $this->moment(600));

        self::assertSame(TicketStatus::Waiting, $ticket->status);
        self::assertNull($ticket->calledAt);
        self::assertNull($ticket->returnBy);
        self::assertSame(['2', '1'], $this->ids($line->callNext(2, $this->moment(700))));
        self::assertSame(1_300, $line->ticket('1')->returnBy?->getTimestamp());
        self::assertSame(1, $line->ticket('1')->stepsBack);
    }

    public function testACalledTicketWithNobodyBehindKeepsItsPlace(): void
    {
        $line = $this->line(2);
        $line->callNext(2, $this->moment(0));

        self::assertSame(TicketStatus::Waiting, $line->stepBack('1', 1, $this->moment(1))->status);
        self::assertSame(1, $line->ticket('1')->stepsBack);
        self::assertSame(['1', '2'], $this->ids($line->tickets()));
    }

    public function testTheRefusals(): void
    {
        $line = $this->line(3);
        $line->call('2', $this->moment(0));
        $line->serve('3', $this->moment(0));

        $this->assertStays($line, 'Nobody waits behind the ticket "1".', TicketStatus::Waiting, static fn (): Ticket => $line->stepBack('1', 1, new DateTimeImmutable('@0')));
        $this->assertStays($line, 'The return window of the ticket "2" ended.', TicketStatus::Called, static fn (): Ticket => $line->stepBack('2', 1, new DateTimeImmutable('@601')));
        $this->assertStays($line, 'The ticket "3" is served.', TicketStatus::Served, static fn (): Ticket => $line->stepBack('3', 1, new DateTimeImmutable('@0')));

        $this->expectExceptionObject(InvalidInput::because('A ticket steps back by at least one place.'));
        $line->stepBack('1', 0, $this->moment(0));
    }

    public function testThePolicyBoundsTheStepsBack(): void
    {
        $line = $this->line(5, new QueuePolicy(maxStepsBack: 2));
        $line->stepBack('1', 1, $this->moment(0));
        $line->callNext(2, $this->moment(0));
        $line->stepBack('1', 1, $this->moment(0));
        $line->markReminded('1');
        $line->call('1', $this->moment(0));

        self::assertTrue($line->ticket('1')->reminded);
        $this->assertStays($line, 'The ticket "1" stepped back 2 times, as many as the policy allows.', TicketStatus::Called, static fn (): Ticket => $line->stepBack('1', 1, new DateTimeImmutable('@0')));

        $none = $this->line(2, new QueuePolicy(maxStepsBack: 0));
        $this->assertStays($none, 'The ticket "1" stepped back 0 times, as many as the policy allows.', TicketStatus::Waiting, static fn (): Ticket => $none->stepBack('1', 1, new DateTimeImmutable('@0')));
    }

    /**
     * Two requests read the same version: the store lets one save, and the other, read again, meets the limit.
     */
    public function testTwoRequestsAtOnceStepBackOnce(): void
    {
        $codec = new LineCodec();
        $stored = $codec->encode($this->line(4));
        $first = $codec->decode($stored);
        $second = $codec->decode($stored);
        $loaded = $first->version();

        $first->stepBack('1', 1, $this->moment(0));
        $second->stepBack('1', 1, $this->moment(0));

        self::assertGreaterThan($loaded, $first->version());

        $save = static function (Line $line) use (&$stored, $loaded, $codec): bool {
            if ($codec->decode($stored)->version() !== $loaded) {
                return false;
            }

            $stored = $codec->encode($line);

            return true;
        };

        self::assertTrue($save($first));
        self::assertFalse($save($second));

        $again = $codec->decode($stored);
        $this->assertStays($again, 'The ticket "1" stepped back 1 times, as many as the policy allows.', TicketStatus::Waiting, static fn (): Ticket => $again->stepBack('1', 1, new DateTimeImmutable('@0')));
        self::assertSame(['2', '1', '3', '4'], $this->ids($again->tickets()));
    }

    public function testAMissedTicketComesBackAtThePlaceItSteppedTo(): void
    {
        $line = $this->line(4);
        $line->stepBack('1', 2, $this->moment(0));
        $line->call('1', $this->moment(0));
        $line->expire($this->moment(601));

        $ticket = $line->requeue('1');

        self::assertSame([1, 1], [$ticket->requeues, $ticket->stepsBack]);
        self::assertSame(3, $line->position('1'));
        self::assertSame(1, $line->markReminded('1')->stepsBack);
    }

    public function testATicketBehindAClosedGroupWaitsForIt(): void
    {
        $line = $this->line(4, new QueuePolicy(reminderPositions: 4, groupSize: 2));
        $line->stepBack('1', 2, $this->moment(0));

        self::assertSame(['2', '3', '1', '4'], $this->ids($line->tickets()));
        self::assertSame(['2'], $this->ids($line->dueReminders($this->moment(0))));
        self::assertSame(['2'], $this->ids($line->callNext(9, $this->moment(0))));
        self::assertSame([], $line->callNext(9, $this->moment(0)));

        $line->openNextGroup();

        self::assertSame(['3', '1', '4'], $this->ids($line->callNext(9, $this->moment(0))));
    }

    public function testRestoringTheCallingOrder(): void
    {
        $line = $this->line(4, new QueuePolicy(maxStepsBack: 2));
        $line->stepBack('1', 3, $this->moment(0));
        $line->stepBack('2', 3, $this->moment(0));

        self::assertSame(['3', '4', '1', '2'], $this->ids(Line::restore($line->policy, $line->tickets())->tickets()));

        $at = $this->moment(0);
        $waiting = static fn (string $id, int $number, int $stepsBack = 0): Ticket => new Ticket($id, $number, 1, null, TicketStatus::Waiting, $at, stepsBack: $stepsBack);
        $refused = [
            'The ticket "a" is not at the place of its number 1.' => [$waiting('b', 2), $waiting('a', 1)],
            'The ticket "c" is not at the place of its number 2.' => [$waiting('b', 3, 1), $waiting('a', 1, 1), $waiting('c', 2)],
            'The ticket "d" is not at the place of its number 1.' => [$waiting('b', 1), $waiting('d', 1, 1)],
            'The ticket "e" is not at the place of its number 3.' => [$waiting('b', 1), $waiting('e', 3, 1)],
            'The ticket "f" has a larger party, more requeues or more steps back than the policy allows.' => [$waiting('b', 1), $waiting('f', 2, 3)],
        ];

        foreach ($refused as $message => $tickets) {
            try {
                Line::restore($line->policy, $tickets);
                self::fail($message);
            } catch (InvalidInput $invalidInput) {
                self::assertSame($message, $invalidInput->getMessage());
            }
        }
    }

    public function testATicketHasNoNegativeStepsBack(): void
    {
        $this->expectException(InvalidInput::class);
        new Ticket('a', 1, 1, null, TicketStatus::Waiting, $this->moment(0), stepsBack: -1);
    }

    /**
     * Over random lines: a step back never moves the ticket ahead of anybody, and never moves anybody else back.
     */
    public function testAStepBackNeverGainsAPlace(): void
    {
        $random = new Randomizer(new Mt19937(54));

        for ($run = 0; $run < 60; ++$run) {
            $line = $this->line(12, new QueuePolicy(maxRequeues: 10, groupSize: 5, maxStepsBack: 10));

            for ($now = 0; $now < 60; ++$now) {
                $id = (string) $random->getInt(1, 12);
                $before = $this->ids($line->tickets());
                $at = $this->moment($now * 200);

                try {
                    match ($random->getInt(0, 5)) {
                        0 => $line->callNext(2, $at, true),
                        1 => $line->call($id, $at),
                        2 => $line->expire($at),
                        3 => $line->requeue($id),
                        default => $line->stepBack($id, $random->getInt(1, 5), $at),
                    };
                } catch (InvalidTransition) {
                    continue;
                }

                $after = $this->ids($line->tickets());

                if ($before !== $after) {
                    self::assertGreaterThan(array_search($id, $before, true), array_search($id, $after, true));
                }

                self::assertSame(array_values(array_diff($before, [$id])), array_values(array_diff($after, [$id])));
                self::assertSame($after, $this->ids(Line::restore($line->policy, $line->tickets())->tickets()));
            }
        }
    }

    private function line(int $tickets, QueuePolicy $policy = new QueuePolicy()): Line
    {
        $line = new Line($policy);

        for ($number = 1; $number <= $tickets; ++$number) {
            $line->join((string) $number, 1, $this->moment(0));
        }

        return $line;
    }

    private function moment(int $timestamp): DateTimeImmutable
    {
        return new DateTimeImmutable('@'.$timestamp);
    }

    /**
     * @param list<Ticket> $tickets
     *
     * @return list<string>
     */
    private function ids(array $tickets): array
    {
        return array_map(static fn (Ticket $ticket): string => $ticket->id, $tickets);
    }

    /**
     * @param callable(): Ticket $step
     */
    private function assertStays(Line $line, string $message, TicketStatus $status, callable $step): void
    {
        $version = $line->version();

        try {
            $step();
            self::fail('The step back is refused.');
        } catch (InvalidTransition $invalidTransition) {
            self::assertSame($message, $invalidTransition->getMessage());
            self::assertSame($status, $invalidTransition->status);
        }

        self::assertSame($version, $line->version());
    }
}
