<?php

declare(strict_types=1);

namespace Phil\VirtualQueue;

use DateTimeImmutable;
use JsonException;
use Phil\VirtualQueue\Exception\InvalidEncoding;
use Phil\VirtualQueue\Exception\InvalidInput;
use Phil\VirtualQueue\Exception\InvalidPolicy;

/**
 * A line as versioned JSON, for a column, a cache entry or a file: its policy, its state and every ticket, times as
 * Unix timestamps. Decoding checks every member and builds the line through its own checks, within a size and a depth
 * limit; it keeps nothing between calls.
 */
final readonly class LineCodec
{
    public const int VERSION = 2;

    public const int MAX_BYTES = 8_388_608;

    private const int MAX_DEPTH = 8;

    private const int MAX_TIMESTAMP = 253_402_300_799;

    /** The version before the steps back, still read. */
    private const int FIRST_VERSION = 1;

    private const array POLICY = ['capacity', 'maxPartySize', 'returnWindow', 'maxRequeues', 'serviceSeconds', 'throughputWindow', 'minSamples', 'reminderSeconds', 'reminderPositions', 'groupSize'];

    private const array LINE = ['v', 'policy', 'open', 'openGroup', 'version', 'tickets'];

    private const array TICKET = ['id', 'number', 'party', 'group', 'status', 'joined', 'called', 'returnBy', 'ended', 'requeues', 'reminded'];

    /** The integer members of a ticket, and whether each may be null. */
    private const array INTEGERS = ['number' => false, 'party' => false, 'group' => true, 'joined' => false, 'called' => true, 'returnBy' => true, 'ended' => true, 'requeues' => false];

    public function encode(Line $line): string
    {
        $policy = $line->policy;
        $tickets = [];

        foreach ($line->tickets() as $ticket) {
            $tickets[] = [
                'id' => $ticket->id,
                'number' => $ticket->number,
                'party' => $ticket->partySize,
                'group' => $ticket->group,
                'status' => $ticket->status->value,
                'joined' => $ticket->joinedAt->getTimestamp(),
                'called' => $ticket->calledAt?->getTimestamp(),
                'returnBy' => $ticket->returnBy?->getTimestamp(),
                'ended' => $ticket->endedAt?->getTimestamp(),
                'requeues' => $ticket->requeues,
                'reminded' => $ticket->reminded,
                'stepsBack' => $ticket->stepsBack,
            ];
        }

        return json_encode([
            'v' => self::VERSION,
            'policy' => [
                'capacity' => $policy->capacity,
                'maxPartySize' => $policy->maxPartySize,
                'returnWindow' => $policy->returnWindow,
                'maxRequeues' => $policy->maxRequeues,
                'serviceSeconds' => $policy->serviceSeconds,
                'throughputWindow' => $policy->throughputWindow,
                'minSamples' => $policy->minSamples,
                'reminderSeconds' => $policy->reminderSeconds,
                'reminderPositions' => $policy->reminderPositions,
                'groupSize' => $policy->groupSize,
                'maxStepsBack' => $policy->maxStepsBack,
            ],
            'open' => $line->isOpen(),
            'openGroup' => $line->openGroup(),
            'version' => $line->version(),
            'tickets' => $tickets,
        ], \JSON_THROW_ON_ERROR);
    }

    /**
     * @throws InvalidEncoding when the JSON is not a line of this version the library would build
     */
    public function decode(string $json): Line
    {
        if (\strlen($json) > self::MAX_BYTES) {
            throw InvalidEncoding::because(\sprintf('A stored line is at most %d bytes.', self::MAX_BYTES));
        }

        try {
            $data = json_decode($json, true, self::MAX_DEPTH, \JSON_THROW_ON_ERROR);
        } catch (JsonException $jsonException) {
            throw InvalidEncoding::because('A stored line is JSON of at most 8 levels.', $jsonException);
        }

        $data = $this->members($data, self::LINE, 'line');

        if (!\in_array($data['v'], [self::FIRST_VERSION, self::VERSION], true)) {
            throw InvalidEncoding::because(\sprintf('The codec reads versions %d and %d of a stored line.', self::FIRST_VERSION, self::VERSION));
        }

        $hasStepsBack = self::VERSION === $data['v'];
        $policy = $this->members($data['policy'], $hasStepsBack ? [...self::POLICY, 'maxStepsBack'] : self::POLICY, 'policy');

        if (!\is_array($data['tickets']) || !array_is_list($data['tickets'])) {
            throw InvalidEncoding::because('The tickets of a stored line are a list.');
        }

        try {
            $policy = new QueuePolicy(
                $this->int($policy, 'capacity'),
                $this->int($policy, 'maxPartySize'),
                $this->int($policy, 'returnWindow'),
                $this->int($policy, 'maxRequeues'),
                $this->int($policy, 'serviceSeconds'),
                $this->int($policy, 'throughputWindow'),
                $this->int($policy, 'minSamples'),
                $this->int($policy, 'reminderSeconds'),
                $this->int($policy, 'reminderPositions'),
                $this->nullableInt($policy, 'groupSize'),
                ...($hasStepsBack ? [$this->int($policy, 'maxStepsBack')] : []),
            );

            $tickets = [];
            $members = $hasStepsBack ? [...self::TICKET, 'stepsBack'] : self::TICKET;

            foreach ($data['tickets'] as $ticket) {
                $tickets[] = $this->ticket($this->members($ticket, $members, 'ticket'));
            }

            return Line::restore($policy, $tickets, $this->bool($data, 'open'), $this->int($data, 'openGroup'), $this->int($data, 'version'));
        } catch (InvalidPolicy|InvalidInput $exception) {
            throw InvalidEncoding::because($exception->getMessage(), $exception);
        }
    }

    /**
     * @param array<string, mixed> $data
     */
    private function ticket(array $data): Ticket
    {
        $status = \is_string($data['status']) ? TicketStatus::tryFrom($data['status']) : null;

        if (!\is_string($data['id']) || null === $status) {
            throw InvalidEncoding::because('A stored ticket has a string identifier and a known status.');
        }

        // One pass over the members, then the values as they are: the codec reads thousands of tickets per line.
        foreach (self::INTEGERS as $key => $nullable) {
            if (!\is_int($data[$key]) && (!$nullable || null !== $data[$key])) {
                throw InvalidEncoding::because(\sprintf('The member "%s" is an integer.', $key));
            }
        }

        /** @var array{id: string, number: int, party: int, group: int|null, joined: int, called: int|null, returnBy: int|null, ended: int|null, requeues: int, reminded: mixed, stepsBack?: mixed} $data */
        return new Ticket(
            $data['id'],
            $data['number'],
            $data['party'],
            $data['group'],
            $status,
            $this->time($data['joined']),
            null === $data['called'] ? null : $this->time($data['called']),
            null === $data['returnBy'] ? null : $this->time($data['returnBy']),
            null === $data['ended'] ? null : $this->time($data['ended']),
            $data['requeues'],
            $this->bool($data, 'reminded'),
            \array_key_exists('stepsBack', $data) ? $this->int($data, 'stepsBack') : 0,
        );
    }

    /**
     * @param list<string> $keys
     *
     * @return array<string, mixed>
     */
    private function members(mixed $data, array $keys, string $what): array
    {
        if (!\is_array($data) || array_keys($data) !== $keys) {
            throw InvalidEncoding::because(\sprintf('A stored %s has the members %s, in that order.', $what, implode(', ', $keys)));
        }

        /** @var array<string, mixed> $data */
        return $data;
    }

    /**
     * @param array<string, mixed> $data
     */
    private function int(array $data, string $key): int
    {
        return \is_int($data[$key]) ? $data[$key] : throw InvalidEncoding::because(\sprintf('The member "%s" is an integer.', $key));
    }

    /**
     * @param array<string, mixed> $data
     */
    private function nullableInt(array $data, string $key): ?int
    {
        return null === $data[$key] ? null : $this->int($data, $key);
    }

    /**
     * @param array<string, mixed> $data
     */
    private function bool(array $data, string $key): bool
    {
        return \is_bool($data[$key]) ? $data[$key] : throw InvalidEncoding::because(\sprintf('The member "%s" is a boolean.', $key));
    }

    private function time(int $timestamp): DateTimeImmutable
    {
        if ($timestamp < 0 || $timestamp > self::MAX_TIMESTAMP) {
            throw InvalidEncoding::because('A stored time is a Unix timestamp from 1970 to the year 9999.');
        }

        return DateTimeImmutable::createFromTimestamp($timestamp);
    }
}
