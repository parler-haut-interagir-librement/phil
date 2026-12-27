<?php

declare(strict_types=1);

namespace Phil\VirtualQueue;

use DateInterval;
use DateTimeImmutable;
use Phil\VirtualQueue\Exception\InvalidInput;

/**
 * One place in a line: the visitor's ticket, its number, the size of the party, its boarding group and where it
 * stands. A ticket is immutable: each step of the line gives a new one. Times are whole seconds, in UTC.
 */
final readonly class Ticket
{
    public const int MAX_ID = 64;

    /**
     * @param string                 $id        the application's identifier of the ticket — a `TicketCode`, an
     *                                          identifier of its own —: an ASCII letter or digit, then letters,
     *                                          digits, `_`, `.`, `:` or `-`, 64 characters at most
     * @param int                    $number    the order in which the ticket joined, from 1, shown to the visitor
     * @param int|null               $group     the boarding group, or null in a line without groups
     * @param DateTimeImmutable|null $calledAt  when the ticket was last called
     * @param DateTimeImmutable|null $returnBy  until when a called visitor may come
     * @param DateTimeImmutable|null $endedAt   when the ticket was served, missed or left
     * @param int                    $requeues  how many times the ticket was put back after being missed
     * @param bool                   $reminded  whether the visitor was reminded that their turn is near
     * @param int                    $stepsBack how many times the visitor stepped back in the line
     *
     * @throws InvalidInput when the identifier, the numbers, the times or the state do not hold together
     */
    public function __construct(
        public string $id,
        public int $number,
        public int $partySize,
        public ?int $group,
        public TicketStatus $status,
        public DateTimeImmutable $joinedAt,
        public ?DateTimeImmutable $calledAt = null,
        public ?DateTimeImmutable $returnBy = null,
        public ?DateTimeImmutable $endedAt = null,
        public int $requeues = 0,
        public bool $reminded = false,
        public int $stepsBack = 0,
    ) {
        if (1 !== preg_match('/^[A-Za-z0-9][A-Za-z0-9_.:-]{0,63}$/D', $id)) {
            throw InvalidInput::because('A ticket identifier is an ASCII letter or digit, then letters, digits, "_", ".", ":" or "-", 64 characters at most.');
        }

        if ($number < 1 || $partySize < 1 || (null !== $group && $group < 1) || $requeues < 0 || $stepsBack < 0) {
            throw InvalidInput::because(\sprintf('The ticket "%s" has a number, a party size and a group of at least 1, and no negative count.', $id));
        }

        $called = $calledAt instanceof DateTimeImmutable;
        $ended = $endedAt instanceof DateTimeImmutable;
        $expected = match ($status) {
            TicketStatus::Waiting => !$called && !$returnBy instanceof DateTimeImmutable && !$ended,
            TicketStatus::Called => $called && $returnBy instanceof DateTimeImmutable && !$ended,
            TicketStatus::Missed => $called && $returnBy instanceof DateTimeImmutable && $ended,
            TicketStatus::Served, TicketStatus::Left => $ended && $called === $returnBy instanceof DateTimeImmutable,
        };

        if (!$expected) {
            throw InvalidInput::because(\sprintf('The times of the ticket "%s" do not match its status "%s".', $id, $status->value));
        }

        // Joined, then called, then the end of the return window and the end of the ticket, each when there is one.
        $joined = $joinedAt->getTimestamp();
        $call = $calledAt?->getTimestamp() ?? $joined;

        if ($call < $joined || ($returnBy?->getTimestamp() ?? $call) < $call || ($endedAt?->getTimestamp() ?? $call) < $call) {
            throw InvalidInput::because(\sprintf('The times of the ticket "%s" go back in time.', $id));
        }
    }

    /**
     * The latest time the ticket knows, as a Unix timestamp: a later step never happens before it.
     */
    public function latest(): int
    {
        $joined = $this->joinedAt->getTimestamp();

        return max($joined, $this->calledAt?->getTimestamp() ?? $joined, $this->endedAt?->getTimestamp() ?? $joined);
    }

    /**
     * Whether the boarding group of the ticket is open: always without groups.
     */
    public function inOpenGroup(int $openGroup): bool
    {
        return null === $this->group || $this->group <= $openGroup;
    }

    /**
     * @internal the line takes each step; an application never calls these
     */
    public function call(DateTimeImmutable $at, int $returnWindow): self
    {
        return $this->copy(TicketStatus::Called, $at, $at->add(new DateInterval(\sprintf('PT%dS', $returnWindow))), null);
    }

    /**
     * @internal
     */
    public function end(TicketStatus $status, DateTimeImmutable $at): self
    {
        return $this->copy($status, $this->calledAt, $this->returnBy, $at);
    }

    /**
     * @internal
     */
    public function requeue(): self
    {
        return new self($this->id, $this->number, $this->partySize, $this->group, TicketStatus::Waiting, $this->joinedAt, requeues: $this->requeues + 1, stepsBack: $this->stepsBack);
    }

    /**
     * @internal
     */
    public function stepBack(): self
    {
        return new self($this->id, $this->number, $this->partySize, $this->group, TicketStatus::Waiting, $this->joinedAt, requeues: $this->requeues, stepsBack: $this->stepsBack + 1);
    }

    /**
     * @internal
     */
    public function remind(): self
    {
        return new self($this->id, $this->number, $this->partySize, $this->group, $this->status, $this->joinedAt, $this->calledAt, $this->returnBy, $this->endedAt, $this->requeues, true, $this->stepsBack);
    }

    private function copy(TicketStatus $status, ?DateTimeImmutable $calledAt, ?DateTimeImmutable $returnBy, ?DateTimeImmutable $endedAt): self
    {
        return new self($this->id, $this->number, $this->partySize, $this->group, $status, $this->joinedAt, $calledAt, $returnBy, $endedAt, $this->requeues, $this->reminded, $this->stepsBack);
    }
}
