<?php

declare(strict_types=1);

namespace Phil\VirtualQueue\Tests\Unit;

use DateTimeImmutable;
use DateTimeZone;
use Phil\VirtualQueue\Exception\InvalidInput;
use Phil\VirtualQueue\Ticket;
use Phil\VirtualQueue\TicketStatus;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(Ticket::class)]
#[CoversClass(TicketStatus::class)]
#[CoversClass(InvalidInput::class)]
final class TicketTest extends TestCase
{
    /**
     * @return iterable<string, array{string, bool}>
     */
    public static function provideIdentifiers(): iterable
    {
        yield 'code' => ['7KQ2MXW9PD', true];
        yield 'uuid' => ['0196f3c2-7d1e-7a2b-9c4d-1e2f3a4b5c6d', true];
        yield 'one character' => ['a', true];
        yield 'punctuation' => ['Z9_.:-x', true];
        yield 'sixty-four characters' => [str_repeat('a', 64), true];
        yield 'sixty-five characters' => [str_repeat('a', 65), false];
        yield 'empty' => ['', false];
        yield 'leading dash' => ['-a', false];
        yield 'leading dot' => ['.a', false];
        yield 'space' => ['a b', false];
        yield 'slash' => ['a/b', false];
        yield 'trailing newline' => ["ab\n", false];
        yield 'accent' => ['é', false];
    }

    #[DataProvider('provideIdentifiers')]
    public function testIdentifiers(string $id, bool $valid): void
    {
        if (!$valid) {
            $this->expectExceptionObject(InvalidInput::because('A ticket identifier is an ASCII letter or digit, then letters, digits, "_", ".", ":" or "-", 64 characters at most.'));
        }

        self::assertSame($id, $this->ticket(id: $id)->id);
    }

    /**
     * @return iterable<string, array{int, int, int|null, int}>
     */
    public static function provideNumbers(): iterable
    {
        yield 'number 0' => [0, 1, null, 0];
        yield 'party 0' => [1, 0, null, 0];
        yield 'group 0' => [1, 1, 0, 0];
        yield 'negative requeues' => [1, 1, 1, -1];
    }

    #[DataProvider('provideNumbers')]
    public function testNumbersAreAtLeastOne(int $number, int $partySize, ?int $group, int $requeues): void
    {
        $this->expectExceptionObject(InvalidInput::because('The ticket "t" has a number, a party size and a group of at least 1, and no negative count.'));
        $this->ticket(number: $number, partySize: $partySize, group: $group, requeues: $requeues);
    }

    public function testANewTicketHasNeverComeBack(): void
    {
        $ticket = new Ticket('t', 1, 1, null, TicketStatus::Waiting, new DateTimeImmutable('@10'));

        self::assertSame(0, $ticket->requeues);
        self::assertFalse($ticket->reminded);
    }

    public function testTheLowestNumbers(): void
    {
        $ticket = $this->ticket(number: 1, partySize: 1, group: 1, requeues: 0);

        self::assertSame(1, $ticket->number);
        self::assertSame(1, $ticket->partySize);
        self::assertSame(1, $ticket->group);
        self::assertSame(0, $ticket->requeues);
        self::assertFalse($ticket->reminded);
        self::assertNull($this->ticket()->group);
    }

    /**
     * @return iterable<string, array{TicketStatus, int|null, int|null, int|null, bool}>
     */
    public static function provideStates(): iterable
    {
        foreach (TicketStatus::cases() as $status) {
            foreach ([null, 20] as $called) {
                foreach ([null, 30] as $returnBy) {
                    foreach ([null, 40] as $ended) {
                        $valid = match ($status) {
                            TicketStatus::Waiting => null === $called && null === $returnBy && null === $ended,
                            TicketStatus::Called => null !== $called && null !== $returnBy && null === $ended,
                            TicketStatus::Missed => !\in_array(null, [$called, $returnBy, $ended], true),
                            TicketStatus::Served, TicketStatus::Left => null !== $ended && (null !== $called) === (null !== $returnBy),
                        };

                        yield \sprintf('%s %s %s %s', $status->value, $called ?? '-', $returnBy ?? '-', $ended ?? '-') => [$status, $called, $returnBy, $ended, $valid];
                    }
                }
            }
        }
    }

    #[DataProvider('provideStates')]
    public function testTheTimesMatchTheStatus(TicketStatus $status, ?int $called, ?int $returnBy, ?int $ended, bool $valid): void
    {
        if (!$valid) {
            $this->expectExceptionObject(InvalidInput::because(\sprintf('The times of the ticket "t" do not match its status "%s".', $status->value)));
        }

        $ticket = $this->ticket(status: $status, calledAt: $this->moment($called), returnBy: $this->moment($returnBy), endedAt: $this->moment($ended));

        self::assertSame($status, $ticket->status);
    }

    /**
     * @return iterable<string, array{TicketStatus, int|null, int|null, int|null, bool}>
     */
    public static function provideOrders(): iterable
    {
        yield 'called when joined' => [TicketStatus::Called, 10, 10, null, true];
        yield 'called before joining' => [TicketStatus::Called, 9, 30, null, false];
        yield 'return before the call' => [TicketStatus::Called, 20, 19, null, false];
        yield 'ended when called' => [TicketStatus::Missed, 20, 30, 20, true];
        yield 'ended before the call' => [TicketStatus::Missed, 20, 30, 19, false];
        yield 'ended when joined' => [TicketStatus::Served, null, null, 10, true];
        yield 'ended before joining' => [TicketStatus::Served, null, null, 9, false];
        yield 'left before the call, after joining' => [TicketStatus::Left, 20, 30, 15, false];
        yield 'ended before the return' => [TicketStatus::Served, 20, 30, 25, true];
    }

    #[DataProvider('provideOrders')]
    public function testTimesGoForward(TicketStatus $status, ?int $called, ?int $returnBy, ?int $ended, bool $valid): void
    {
        if (!$valid) {
            $this->expectExceptionObject(InvalidInput::because('The times of the ticket "t" go back in time.'));
        }

        self::assertSame($status, $this->ticket(status: $status, calledAt: $this->moment($called), returnBy: $this->moment($returnBy), endedAt: $this->moment($ended))->status);
    }

    public function testLatest(): void
    {
        self::assertSame(10, $this->ticket()->latest());
        self::assertSame(20, $this->ticket(status: TicketStatus::Called, calledAt: $this->moment(20), returnBy: $this->moment(80))->latest());
        self::assertSame(40, $this->ticket(status: TicketStatus::Missed, calledAt: $this->moment(20), returnBy: $this->moment(30), endedAt: $this->moment(40))->latest());
        self::assertSame(15, $this->ticket(status: TicketStatus::Left, endedAt: $this->moment(15))->latest());

        // Before 1970 as well: a time is never taken for zero.
        $before = new DateTimeImmutable('@-50');

        self::assertSame(-50, new Ticket('t', 1, 1, null, TicketStatus::Waiting, $before)->latest());
        self::assertSame(-40, new Ticket('t', 1, 1, null, TicketStatus::Called, $before, $this->moment(-40), $this->moment(-10))->latest());
        self::assertSame(-30, new Ticket('t', 1, 1, null, TicketStatus::Left, $before, endedAt: $this->moment(-30))->latest());
    }

    public function testGroups(): void
    {
        self::assertTrue($this->ticket()->inOpenGroup(1));
        self::assertTrue($this->ticket(group: 2)->inOpenGroup(2));
        self::assertTrue($this->ticket(group: 2)->inOpenGroup(3));
        self::assertFalse($this->ticket(group: 2)->inOpenGroup(1));
    }

    public function testTheSteps(): void
    {
        $ticket = $this->ticket(number: 4, partySize: 3, group: 2);
        $called = $ticket->call($this->time(20), 600);

        self::assertSame(TicketStatus::Called, $called->status);
        self::assertSame(20, $called->calledAt?->getTimestamp());
        self::assertSame(620, $called->returnBy?->getTimestamp());
        self::assertNull($called->endedAt);
        self::assertSame([4, 3, 2, 10], [$called->number, $called->partySize, $called->group, $called->joinedAt->getTimestamp()]);

        $missed = $called->remind()->end(TicketStatus::Missed, $this->time(700));

        self::assertSame(TicketStatus::Missed, $missed->status);
        self::assertSame([20, 620, 700], [$missed->calledAt?->getTimestamp(), $missed->returnBy?->getTimestamp(), $missed->endedAt?->getTimestamp()]);
        self::assertTrue($missed->reminded);

        $back = $missed->requeue();

        self::assertSame(TicketStatus::Waiting, $back->status);
        self::assertSame(1, $back->requeues);
        self::assertFalse($back->reminded);
        self::assertNull($back->calledAt);
        self::assertNull($back->returnBy);
        self::assertSame([4, 3, 2, 't'], [$back->number, $back->partySize, $back->group, $back->id]);
        self::assertSame(2, $back->call($this->time(800), 60)->end(TicketStatus::Missed, $this->time(900))->requeue()->requeues);

        $reminded = $back->remind();

        self::assertTrue($reminded->reminded);
        self::assertSame(1, $reminded->requeues);
        self::assertSame(TicketStatus::Waiting, $reminded->status);
        self::assertTrue($reminded->call($this->time(800), 60)->reminded);
        self::assertSame(1, $reminded->call($this->time(800), 60)->end(TicketStatus::Served, $this->time(820))->requeues);
    }

    public function testActiveStatuses(): void
    {
        self::assertTrue(TicketStatus::Waiting->isActive());
        self::assertTrue(TicketStatus::Called->isActive());
        self::assertFalse(TicketStatus::Served->isActive());
        self::assertFalse(TicketStatus::Missed->isActive());
        self::assertFalse(TicketStatus::Left->isActive());
    }

    private function time(int $timestamp): DateTimeImmutable
    {
        return new DateTimeImmutable('@'.$timestamp);
    }

    private function moment(?int $timestamp): ?DateTimeImmutable
    {
        return null === $timestamp ? null : new DateTimeImmutable('@'.$timestamp);
    }

    private function ticket(
        string $id = 't',
        int $number = 1,
        int $partySize = 2,
        ?int $group = null,
        TicketStatus $status = TicketStatus::Waiting,
        ?DateTimeImmutable $calledAt = null,
        ?DateTimeImmutable $returnBy = null,
        ?DateTimeImmutable $endedAt = null,
        int $requeues = 0,
    ): Ticket {
        return new Ticket($id, $number, $partySize, $group, $status, new DateTimeImmutable('@10'), $calledAt, $returnBy, $endedAt, $requeues);
    }

    public function testAVisitorHasTheWholeWindowWhenTheClocksGoBack(): void
    {
        $at = new DateTimeImmutable('2026-11-01T01:45:00-04:00')->setTimezone(new DateTimeZone('America/Toronto'));

        self::assertSame($at->getTimestamp() + 1_800, $this->ticket()->call($at, 1_800)->returnBy?->getTimestamp());
    }
}
