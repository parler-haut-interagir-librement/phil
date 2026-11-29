<?php

declare(strict_types=1);

namespace Phil\VirtualQueue;

/**
 * How long a waiting ticket should wait before its call, and how many parties are ahead of it.
 */
final readonly class Estimate
{
    /**
     * @param int $partiesAhead the waiting parties called before this one, whatever their group
     * @param int $seconds      the estimated wait, rounded up to the second
     */
    public function __construct(
        public int $partiesAhead,
        public int $seconds,
        public EstimateBasis $basis,
    ) {
    }

    /**
     * The estimated wait rounded up to the minute, for a screen or a message.
     */
    public function minutes(): int
    {
        return intdiv($this->seconds + 59, 60);
    }
}
