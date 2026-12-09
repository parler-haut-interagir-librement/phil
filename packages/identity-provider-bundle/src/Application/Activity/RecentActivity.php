<?php

declare(strict_types=1);

namespace Phil\IdentityProviderBundle\Application\Activity;

use Phil\IdentityProviderBundle\Application\Contract\ActivityLog;
use Phil\IdentityProviderBundle\Domain\Model\Account\Account;
use Psr\Clock\ClockInterface;

/**
 * What an account went through lately, for its owner to spot what they did not do: sign-ins and failed attempts,
 * devices and methods added or removed, sensitive changes. The events the page leaves out — such as tokens issued at
 * every refresh — are skipped, and no more than `$maxRead` events are read, so that a busy account costs a bounded read.
 */
final readonly class RecentActivity
{
    public const int DEFAULT_DAYS = 90;

    public const int DEFAULT_LIMIT = 50;

    public const int DEFAULT_MAX_READ = 5000;

    public function __construct(
        private ActivityLog $log,
        private ClockInterface $clock,
        private int $days = self::DEFAULT_DAYS,
        private int $limit = self::DEFAULT_LIMIT,
        private int $maxRead = self::DEFAULT_MAX_READ,
    ) {
    }

    /**
     * @return list<ActivityEntry> the latest first, at most `$limit`
     */
    public function of(Account $account): array
    {
        $since = $this->clock->now()->modify(\sprintf('-%d days', $this->days));
        $shown = [];
        $read = 0;

        foreach ($this->log->entries($account->id(), $since) as $entry) {
            if ($entry->kind() instanceof ActivityKind) {
                $shown[] = $entry;
            }

            if (\count($shown) >= $this->limit || ++$read >= $this->maxRead) {
                break;
            }
        }

        return $shown;
    }
}
