<?php

declare(strict_types=1);

namespace Phil\VirtualQueue;

use Phil\VirtualQueue\Exception\InvalidPolicy;

/**
 * The rules of one line: how many tickets it gives, how large a party may be, how long a called visitor has to come
 * back, how often they may step back, how waits are estimated, when visitors are reminded, and whether tickets are
 * called by groups. Every setting is checked when the policy is built; times are in seconds.
 */
final readonly class QueuePolicy
{
    public const int MAX_CAPACITY = 20_000;

    public const int MAX_PARTY_SIZE = 1_000;

    public const int MAX_SECONDS = 86_400;

    /**
     * @param int      $capacity          the tickets the line gives in all, from 1 to 20,000: a line serves one
     *                                    session or one day, and a new line starts the next
     * @param int      $maxPartySize      the people one ticket may hold, from 1 to 1,000
     * @param int      $returnWindow      how long a called visitor has to come, from 30 seconds to a day
     * @param int      $maxRequeues       how many times a missed ticket may be put back in the line, from 0 to 10
     * @param int      $serviceSeconds    the time one party takes, from 1 second to a day, used until enough parties
     *                                    were served to measure the pace
     * @param int      $throughputWindow  how far back the pace is measured, from 60 seconds to a day
     * @param int      $minSamples        the parties served during that window before the pace is measured, from 1 to
     *                                    1,000
     * @param int      $reminderSeconds   remind a visitor when the estimated wait falls to this, from 0 (never) to a
     *                                    day
     * @param int      $reminderPositions remind a visitor when fewer parties than this are ahead, from 0 (never) to
     *                                    the capacity
     * @param int|null $groupSize         the tickets of one boarding group, from 1 to the capacity; null calls every
     *                                    ticket in order, without groups
     * @param int      $maxStepsBack      how many times a visitor may step back in the line to get more time, from 0
     *                                    (never) to 10
     *
     * @throws InvalidPolicy when a setting is outside its range
     */
    public function __construct(
        public int $capacity = 1_000,
        public int $maxPartySize = 8,
        public int $returnWindow = 600,
        public int $maxRequeues = 1,
        public int $serviceSeconds = 120,
        public int $throughputWindow = 1_800,
        public int $minSamples = 3,
        public int $reminderSeconds = 600,
        public int $reminderPositions = 3,
        public ?int $groupSize = null,
        public int $maxStepsBack = 1,
    ) {
        $this->check('capacity', $capacity, 1, self::MAX_CAPACITY);
        $this->check('maxPartySize', $maxPartySize, 1, self::MAX_PARTY_SIZE);
        $this->check('returnWindow', $returnWindow, 30, self::MAX_SECONDS);
        $this->check('maxRequeues', $maxRequeues, 0, 10);
        $this->check('serviceSeconds', $serviceSeconds, 1, self::MAX_SECONDS);
        $this->check('throughputWindow', $throughputWindow, 60, self::MAX_SECONDS);
        $this->check('minSamples', $minSamples, 1, 1_000);
        $this->check('reminderSeconds', $reminderSeconds, 0, self::MAX_SECONDS);
        $this->check('reminderPositions', $reminderPositions, 0, $capacity);
        $this->check('maxStepsBack', $maxStepsBack, 0, 10);

        if (null !== $groupSize) {
            $this->check('groupSize', $groupSize, 1, $capacity);
        }
    }

    /**
     * The boarding group of a ticket number, or null without groups.
     */
    public function groupOf(int $number): ?int
    {
        return null === $this->groupSize ? null : intdiv($number - 1, $this->groupSize) + 1;
    }

    /**
     * The last group the capacity allows: 1 without groups.
     */
    public function lastGroup(): int
    {
        return null === $this->groupSize ? 1 : intdiv($this->capacity - 1, $this->groupSize) + 1;
    }

    private function check(string $name, int $value, int $min, int $max): void
    {
        if ($value < $min || $value > $max) {
            throw InvalidPolicy::because(\sprintf('The setting "%s" is from %d to %d, %d given.', $name, $min, $max, $value));
        }
    }
}
