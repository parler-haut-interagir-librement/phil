<?php

declare(strict_types=1);

namespace Phil\VirtualQueue;

use DateTimeImmutable;
use Phil\VirtualQueue\Exception\InvalidInput;
use Phil\VirtualQueue\Exception\InvalidTransition;
use Phil\VirtualQueue\Exception\JoinRefused;

/**
 * The virtual line of one booth or one activity, for one session or one day: visitors join it from anywhere, the
 * staff call the next parties, a called visitor has a return window to come, and a visitor who missed it may be put
 * back, and one who needs more time may step back. Waits are estimated on the pace measured over the last parties
 * served.
 *
 * The line is the state the application loads, changes and saves in one transaction, under a lock or by its
 * `version()`: it keeps nothing outside itself, so one worker serves any number of lines. Tickets stay in the line
 * once served, missed or left, which bounds it by its capacity and keeps the measure of the pace.
 */
final class Line
{
    /** @var array<string, Ticket> the tickets by identifier, in calling order: by number, but for the steps back */
    private array $tickets = [];

    private bool $open = true;

    private int $openGroup = 1;

    private int $version = 0;

    public function __construct(
        public readonly QueuePolicy $policy = new QueuePolicy(),
    ) {
    }

    /**
     * Builds a line back from its stored state.
     *
     * @param list<Ticket> $tickets numbered from 1, in calling order, as `tickets()` gives them
     *
     * @throws InvalidInput when the tickets do not fit the policy or the state does not hold together
     */
    public static function restore(QueuePolicy $policy, array $tickets, bool $open = true, int $openGroup = 1, int $version = 0): self
    {
        $line = new self($policy);

        if (\count($tickets) > $policy->capacity) {
            throw InvalidInput::because(\sprintf('The line holds at most %d tickets.', $policy->capacity));
        }

        if ($openGroup < 1 || $openGroup > $policy->lastGroup() || $version < 0) {
            throw InvalidInput::because(\sprintf('The open group is from 1 to %d and the version is not negative.', $policy->lastGroup()));
        }

        $count = \count($tickets);
        $numbers = [];
        $highest = 0;

        foreach ($tickets as $ticket) {
            $number = $ticket->number;

            // Only a ticket that stepped back may come after a higher number.
            if ($number > $count || isset($numbers[$number]) || (0 === $ticket->stepsBack && $number < $highest)) {
                throw InvalidInput::because(\sprintf('The ticket "%s" is not at the place of its number %d.', $ticket->id, $number));
            }

            if ($ticket->group !== $policy->groupOf($number)) {
                throw InvalidInput::because(\sprintf('The ticket "%s" is not in the group of its number %d.', $ticket->id, $number));
            }

            $numbers[$number] = $number;
            $highest = max($highest, $number);

            if ($ticket->partySize > $policy->maxPartySize || $ticket->requeues > $policy->maxRequeues || $ticket->stepsBack > $policy->maxStepsBack) {
                throw InvalidInput::because(\sprintf('The ticket "%s" has a larger party, more requeues or more steps back than the policy allows.', $ticket->id));
            }

            if (isset($line->tickets[$ticket->id])) {
                throw InvalidInput::because(\sprintf('The ticket "%s" is in the line twice.', $ticket->id));
            }

            $line->tickets[$ticket->id] = $ticket;
        }

        $line->open = $open;
        $line->openGroup = $openGroup;
        $line->version = $version;

        return $line;
    }

    /**
     * Gives a ticket to a party.
     *
     * @throws JoinRefused  when the line is closed or full, the party size is outside the policy, or the ticket is
     *                      already in the line
     * @throws InvalidInput when the identifier is not one the line accepts
     */
    public function join(string $id, int $partySize, DateTimeImmutable $now): Ticket
    {
        $reason = match (true) {
            !$this->open => Refusal::Closed,
            \count($this->tickets) >= $this->policy->capacity => Refusal::Full,
            $partySize < 1 || $partySize > $this->policy->maxPartySize => Refusal::PartySize,
            isset($this->tickets[$id]) => Refusal::Duplicate,
            default => null,
        };

        if (null !== $reason) {
            throw JoinRefused::because($reason);
        }

        $number = \count($this->tickets) + 1;
        $ticket = new Ticket($id, $number, $partySize, $this->policy->groupOf($number), TicketStatus::Waiting, $this->second($now->getTimestamp()));

        return $this->put($ticket);
    }

    /**
     * Calls the next waiting parties of the open groups, in the order they joined, within the seats free. A party
     * larger than the seats left stops the call, unless `$fillGaps` lets the smaller parties behind it take those seats.
     *
     * @return list<Ticket> the tickets called, each with its return window
     *
     * @throws InvalidInput when fewer than one seat is free
     */
    public function callNext(int $seats, DateTimeImmutable $now, bool $fillGaps = false): array
    {
        if ($seats < 1) {
            throw InvalidInput::because('A call has at least one seat.');
        }

        $called = [];

        foreach ($this->tickets as $ticket) {
            if (TicketStatus::Waiting !== $ticket->status) {
                continue;
            }

            // The tickets behind the first one of a closed group are in closed groups too, or chose to wait behind it.
            if (!$ticket->inOpenGroup($this->openGroup)) {
                return $called;
            }

            if ($ticket->partySize > $seats) {
                if ($fillGaps) {
                    continue;
                }

                break;
            }

            $seats -= $ticket->partySize;
            $called[] = $this->put($ticket->call($this->at($now, $ticket), $this->policy->returnWindow));
        }

        return $called;
    }

    /**
     * Calls one waiting ticket out of its turn and of its group: a visitor with a need, a party the staff fit in.
     *
     * @throws InvalidInput      when the line has no such ticket
     * @throws InvalidTransition when the ticket is not waiting
     */
    public function call(string $id, DateTimeImmutable $now): Ticket
    {
        $ticket = $this->expect($id, TicketStatus::Waiting);

        return $this->put($ticket->call($this->at($now, $ticket), $this->policy->returnWindow));
    }

    /**
     * Marks a ticket served: the visitor came. A waiting ticket may be served without a call, at a quiet moment.
     *
     * @throws InvalidInput      when the line has no such ticket
     * @throws InvalidTransition when the ticket is neither waiting nor called
     */
    public function serve(string $id, DateTimeImmutable $now): Ticket
    {
        $ticket = $this->expect($id, TicketStatus::Waiting, TicketStatus::Called);

        return $this->put($ticket->end(TicketStatus::Served, $this->at($now, $ticket)));
    }

    /**
     * Takes a ticket out of the line: the visitor gave up, or the staff removed it.
     *
     * @throws InvalidInput      when the line has no such ticket
     * @throws InvalidTransition when the ticket is neither waiting nor called
     */
    public function leave(string $id, DateTimeImmutable $now): Ticket
    {
        $ticket = $this->expect($id, TicketStatus::Waiting, TicketStatus::Called);

        return $this->put($ticket->end(TicketStatus::Left, $this->at($now, $ticket)));
    }

    /**
     * Marks missed every called ticket whose return window ended before now; the application runs it before each
     * call, or on a schedule.
     *
     * @return list<Ticket> the tickets missed
     */
    public function expire(DateTimeImmutable $now): array
    {
        $missed = [];
        $at = $this->second($now->getTimestamp());

        foreach ($this->tickets as $ticket) {
            if (TicketStatus::Called === $ticket->status && $ticket->returnBy < $at) {
                $missed[] = $this->put($ticket->end(TicketStatus::Missed, $this->at($now, $ticket)));
            }
        }

        return $missed;
    }

    /**
     * Puts a missed ticket back in the line, with its number and at the place it had: it is called again before the
     * tickets behind it. The policy bounds how many times a ticket comes back.
     *
     * @throws InvalidInput      when the line has no such ticket
     * @throws InvalidTransition when the ticket was not missed, or came back as many times as the policy allows
     */
    public function requeue(string $id): Ticket
    {
        $ticket = $this->expect($id, TicketStatus::Missed);

        if ($ticket->requeues >= $this->policy->maxRequeues) {
            throw InvalidTransition::because(\sprintf('The ticket "%s" came back %d times, as many as the policy allows.', $id, $ticket->requeues), $ticket->status);
        }

        return $this->put($ticket->requeue());
    }

    /**
     * Gives a visitor more time: their ticket keeps its number and goes behind the next waiting parties, as many as
     * asked or as there are. A called ticket waits again; with nobody behind it, it keeps its place. The policy bounds
     * how many times a ticket steps back.
     *
     * A ticket that goes behind a party of a boarding group not open yet waits for that group to open.
     *
     * @param int $places how many waiting parties to let pass, at least 1
     *
     * @throws InvalidInput      when the line has no such ticket, or fewer than one place is asked
     * @throws InvalidTransition when the ticket is neither waiting nor called, its return window ended, it stepped
     *                           back as many times as the policy allows, or it waits with nobody behind it
     */
    public function stepBack(string $id, int $places, DateTimeImmutable $now): Ticket
    {
        if ($places < 1) {
            throw InvalidInput::because('A ticket steps back by at least one place.');
        }

        $ticket = $this->expect($id, TicketStatus::Waiting, TicketStatus::Called);

        if ($ticket->returnBy instanceof DateTimeImmutable && $ticket->returnBy->getTimestamp() < $now->getTimestamp()) {
            throw InvalidTransition::because(\sprintf('The return window of the ticket "%s" ended.', $id), $ticket->status);
        }

        if ($ticket->stepsBack >= $this->policy->maxStepsBack) {
            throw InvalidTransition::because(\sprintf('The ticket "%s" stepped back %d times, as many as the policy allows.', $id, $ticket->stepsBack), $ticket->status);
        }

        $last = $this->waitingBehind($ticket, $places);

        if (!$last instanceof Ticket) {
            if (TicketStatus::Waiting === $ticket->status) {
                throw InvalidTransition::because(\sprintf('Nobody waits behind the ticket "%s".', $id), $ticket->status);
            }

            return $this->put($ticket->stepBack());
        }

        $tickets = [];

        // Rebuilt one by one: PHP makes an integer key of an identifier of digits, which the array functions renumber.
        foreach ($this->tickets as $other) {
            if ($other !== $ticket) {
                $tickets[$other->id] = $other;
            }

            if ($other === $last) {
                $tickets[$ticket->id] = $ticket;
            }
        }

        $this->tickets = $tickets;

        return $this->put($ticket->stepBack());
    }

    /**
     * The waiting tickets whose turn is near and whose visitor was not reminded yet: fewer parties ahead than the
     * policy's reminder positions, or an estimated wait within its reminder seconds, ahead of any group not open yet.
     * The application sends each reminder, then calls `markReminded()`.
     *
     * @return list<Ticket>
     */
    public function dueReminders(DateTimeImmutable $now): array
    {
        [$pace] = $this->pace($now);
        $positions = $this->policy->reminderPositions;
        $seconds = $this->policy->reminderSeconds;
        $due = [];
        $ahead = 0;

        foreach ($this->tickets as $ticket) {
            if (TicketStatus::Waiting !== $ticket->status) {
                continue;
            }

            if (!$ticket->inOpenGroup($this->openGroup)) {
                break;
            }

            if (!$ticket->reminded && ($ahead < $positions || ($seconds > 0 && $this->wait($ahead, $pace) <= $seconds))) {
                $due[] = $ticket;
            }

            ++$ahead;
        }

        return $due;
    }

    /**
     * Records that the visitor of a waiting ticket was reminded.
     *
     * @throws InvalidInput      when the line has no such ticket
     * @throws InvalidTransition when the ticket is not waiting
     */
    public function markReminded(string $id): Ticket
    {
        return $this->put($this->expect($id, TicketStatus::Waiting)->remind());
    }

    /**
     * Estimates the wait of a waiting ticket: the waiting parties ahead of it times the pace measured over the
     * throughput window, or times the policy's service time when too few parties were served during it. The wait
     * of a group not open yet also depends on when the staff open it.
     *
     * @throws InvalidInput      when the line has no such ticket
     * @throws InvalidTransition when the ticket is not waiting
     */
    public function estimate(string $id, DateTimeImmutable $now): Estimate
    {
        $number = $this->expect($id, TicketStatus::Waiting)->number;
        $ahead = 0;

        foreach ($this->tickets as $ticket) {
            if ($ticket->number === $number) {
                break;
            }

            if (TicketStatus::Waiting === $ticket->status) {
                ++$ahead;
            }
        }

        [$pace, $basis] = $this->pace($now);

        return new Estimate($ahead, $this->wait($ahead, $pace), $basis);
    }

    /**
     * The place of a waiting ticket among the waiting tickets, from 1; null when it is not waiting.
     *
     * @throws InvalidInput when the line has no such ticket
     */
    public function position(string $id): ?int
    {
        if (TicketStatus::Waiting !== $this->ticket($id)->status) {
            return null;
        }

        $position = 0;

        foreach ($this->tickets as $ticket) {
            if (TicketStatus::Waiting === $ticket->status) {
                ++$position;
            }

            if ($ticket->id === $id) {
                break;
            }
        }

        return $position;
    }

    /**
     * Opens the next boarding group: its tickets may be called and reminded.
     *
     * @return int the group now open
     *
     * @throws InvalidTransition when the line has no groups, or its last group is open
     */
    public function openNextGroup(): int
    {
        if ($this->openGroup >= $this->policy->lastGroup()) {
            throw InvalidTransition::because('The line has no group left to open.');
        }

        ++$this->version;

        return ++$this->openGroup;
    }

    /**
     * Lets visitors join the line.
     */
    public function open(): void
    {
        if (!$this->open) {
            $this->open = true;
            ++$this->version;
        }
    }

    /**
     * Stops visitors from joining the line; the tickets given are still called and served.
     */
    public function close(): void
    {
        if ($this->open) {
            $this->open = false;
            ++$this->version;
        }
    }

    public function isOpen(): bool
    {
        return $this->open;
    }

    /**
     * The last boarding group open: 1 in a line without groups.
     */
    public function openGroup(): int
    {
        return $this->openGroup;
    }

    /**
     * How many times the line changed: the application saves it only over the version it loaded.
     */
    public function version(): int
    {
        return $this->version;
    }

    /**
     * @throws InvalidInput when the line has no such ticket
     */
    public function ticket(string $id): Ticket
    {
        return $this->tickets[$id] ?? throw InvalidInput::because(\sprintf('The line has no ticket "%s".', $id));
    }

    public function has(string $id): bool
    {
        return isset($this->tickets[$id]);
    }

    /**
     * Every ticket, in calling order: by number, but for the tickets that stepped back.
     *
     * @return list<Ticket>
     */
    public function tickets(): array
    {
        return array_values($this->tickets);
    }

    /**
     * The tickets of one status, in calling order.
     *
     * @return list<Ticket>
     */
    public function withStatus(TicketStatus $status): array
    {
        return array_values(array_filter($this->tickets, static fn (Ticket $ticket): bool => $ticket->status === $status));
    }

    /**
     * The people of the waiting tickets.
     */
    public function waitingPeople(): int
    {
        $people = 0;

        foreach ($this->tickets as $ticket) {
            if (TicketStatus::Waiting === $ticket->status) {
                $people += $ticket->partySize;
            }
        }

        return $people;
    }

    /**
     * The last of the next waiting tickets behind this one, up to a count; null when nobody waits behind it.
     */
    private function waitingBehind(Ticket $ticket, int $count): ?Ticket
    {
        $last = null;
        $behind = false;

        foreach ($this->tickets as $other) {
            if ($behind && TicketStatus::Waiting === $other->status) {
                $last = $other;

                if (0 === --$count) {
                    break;
                }
            }

            $behind = $behind || $other === $ticket;
        }

        return $last;
    }

    private function put(Ticket $ticket): Ticket
    {
        $this->tickets[$ticket->id] = $ticket;
        ++$this->version;

        return $ticket;
    }

    private function expect(string $id, TicketStatus ...$statuses): Ticket
    {
        $ticket = $this->ticket($id);

        if (!\in_array($ticket->status, $statuses, true)) {
            throw InvalidTransition::because(\sprintf('The ticket "%s" is %s.', $id, $ticket->status->value), $ticket->status);
        }

        return $ticket;
    }

    /**
     * Now, never before the latest time of the ticket: a clock a little behind on another server keeps its times in
     * order.
     */
    private function at(DateTimeImmutable $now, Ticket $ticket): DateTimeImmutable
    {
        return $this->second(max($now->getTimestamp(), $ticket->latest()));
    }

    /**
     * The seconds one party takes: measured over the parties served during the throughput window, up to now, when
     * there are enough of them, or the policy's service time.
     *
     * @return array{float, EstimateBasis}
     */
    private function pace(DateTimeImmutable $now): array
    {
        $now = $now->getTimestamp();
        $since = $now - $this->policy->throughputWindow;
        $served = 0;
        $oldest = $now;

        foreach ($this->tickets as $ticket) {
            $ended = $ticket->endedAt?->getTimestamp();

            if (TicketStatus::Served === $ticket->status && $ended > $since && $ended <= $now) {
                ++$served;
                $oldest = min($oldest, $ended);
            }
        }

        if ($served < $this->policy->minSamples) {
            return [$this->policy->serviceSeconds, EstimateBasis::Configured];
        }

        return [($now - $oldest) / $served, EstimateBasis::Measured];
    }

    private function wait(int $ahead, float $pace): int
    {
        return (int) ceil($ahead * $pace);
    }

    private function second(int $timestamp): DateTimeImmutable
    {
        return new DateTimeImmutable('@'.$timestamp);
    }
}
