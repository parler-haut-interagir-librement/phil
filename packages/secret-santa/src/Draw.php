<?php

declare(strict_types=1);

namespace Phil\SecretSanta;

use Countable;
use Phil\SecretSanta\Exception\InvalidInput;

/**
 * A complete draw: every participant gives exactly one gift and receives exactly one, never to themselves.
 *
 * The draw is a value: it holds identifiers only, in byte order of the givers, and says nothing to anyone. The
 * application shows each giver their own receiver through `receiverOf()`, and decides who else may read the rest.
 */
final readonly class Draw implements Countable
{
    public const int MAX_PARTICIPANTS = 1_000;

    /** @var list<string> */
    private array $givers;

    /** @var array<string, string> giver => receiver */
    private array $receivers;

    /** @var array<string, string> receiver => giver */
    private array $giversByReceiver;

    /**
     * @param array<array-key, mixed> $receivers each giver's receiver, keyed by giver; every value is checked
     */
    public function __construct(array $receivers)
    {
        $givers = [];

        foreach (array_keys($receivers) as $giver) {
            $givers[] = (string) $giver;
        }

        $givers = Identifier::checkList($givers, 2, self::MAX_PARTICIPANTS);
        $byGiver = [];
        $byReceiver = [];

        foreach ($givers as $giver) {
            $receiver = $receivers[$giver];

            if (!\is_string($receiver) || !isset($receivers[$receiver])) {
                throw InvalidInput::because('Every receiver of a draw is also one of its givers.');
            }

            if ($receiver === $giver) {
                throw InvalidInput::because('Nobody gives a gift to themselves.');
            }

            if (isset($byReceiver[$receiver])) {
                throw InvalidInput::because('Every participant receives exactly one gift.');
            }

            $byGiver[$giver] = $receiver;
            $byReceiver[$receiver] = $giver;
        }

        $this->givers = $givers;
        $this->receivers = $byGiver;
        $this->giversByReceiver = $byReceiver;
    }

    /**
     * @param iterable<Pair> $pairs
     */
    public static function fromPairs(iterable $pairs): self
    {
        $receivers = [];

        foreach ($pairs as $pair) {
            if (isset($receivers[$pair->giver])) {
                throw InvalidInput::because('Every participant gives exactly one gift.');
            }

            $receivers[$pair->giver] = $pair->receiver;
        }

        return new self($receivers);
    }

    /**
     * The person `$giver` gives to: the only part of the draw a giver needs to see.
     */
    public function receiverOf(string $giver): string
    {
        return $this->receivers[$giver] ?? throw InvalidInput::because('This participant is not in the draw.');
    }

    /**
     * The person who gives to `$receiver`.
     */
    public function giverOf(string $receiver): string
    {
        return $this->giversByReceiver[$receiver] ?? throw InvalidInput::because('This participant is not in the draw.');
    }

    public function has(string $participant): bool
    {
        return isset($this->receivers[$participant]);
    }

    /**
     * @return list<string> every participant, in byte order
     */
    public function participants(): array
    {
        return $this->givers;
    }

    /**
     * @return list<Pair> every gift, in byte order of the givers
     */
    public function pairs(): array
    {
        $pairs = [];

        foreach ($this->givers as $giver) {
            $pairs[] = new Pair($giver, $this->receivers[$giver]);
        }

        return $pairs;
    }

    /**
     * @return list<list<string>> the loops of the draw, each from its first giver in byte order, ordered by that giver
     */
    public function cycles(): array
    {
        $seen = [];
        $cycles = [];

        foreach ($this->givers as $start) {
            if (isset($seen[$start])) {
                continue;
            }

            $cycle = [];
            $current = $start;

            do {
                $seen[$current] = true;
                $cycle[] = $current;
                $current = $this->receivers[$current];
            } while ($current !== $start);

            $cycles[] = $cycle;
        }

        return $cycles;
    }

    public function isSingleCycle(): bool
    {
        return 1 === \count($this->cycles());
    }

    /**
     * Whether two participants give to each other.
     */
    public function hasMutualPairs(): bool
    {
        return array_any($this->givers, fn (string $giver): bool => $this->receivers[$this->receivers[$giver]] === $giver);
    }

    public function count(): int
    {
        return \count($this->givers);
    }
}
