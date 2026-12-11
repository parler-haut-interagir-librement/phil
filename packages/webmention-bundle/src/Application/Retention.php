<?php

declare(strict_types=1);

namespace Phil\WebmentionBundle\Application;

use Phil\WebmentionBundle\Domain\Contract\MentionStore;
use Psr\Clock\ClockInterface;

/**
 * How long a discarded mention is kept: one rejected by its verification, or whose page is gone, holds the address
 * and maybe the name of someone who did not ask to be shown here. Past the retention it is erased, as the Quebec Law
 * 25 asks of personal information whose purpose is fulfilled. Until then it lets a moderator see why a page was
 * refused; a held, shown or refused mention is never purged.
 */
final readonly class Retention
{
    public const int DEFAULT_DAYS = 30;

    /**
     * @param positive-int $days
     */
    public function __construct(
        private MentionStore $store,
        private ClockInterface $clock,
        private int $days = self::DEFAULT_DAYS,
    ) {
    }

    /**
     * @return int how many mentions were erased
     */
    public function purge(): int
    {
        return $this->store->purge($this->clock->now()->modify(\sprintf('-%d days', $this->days)));
    }
}
