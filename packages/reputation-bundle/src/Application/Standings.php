<?php

declare(strict_types=1);

namespace Phil\ReputationBundle\Application;

use Phil\Reputation\Identifier;
use Phil\Reputation\Reputation;
use Phil\Reputation\Standing;
use Psr\Clock\ClockInterface;
use Symfony\Contracts\Cache\CacheInterface;
use Symfony\Contracts\Cache\ItemInterface;

/**
 * Where members stand, read from the ledger once and then from the cache: a standing goes through every entry of its
 * member.
 *
 * A change made by `Recognitions` drops the member's standing. A reader who computed one just before the change may
 * still store it just after: the lifetime bounds how long it lasts.
 */
final readonly class Standings
{
    public function __construct(
        private Reputation $reputation,
        private ClockInterface $clock,
        private ?CacheInterface $cache = null,
        private int $lifetime = 300,
    ) {
    }

    public function of(string $member): Standing
    {
        $member = Identifier::member($member);

        if (!$this->cache instanceof CacheInterface) {
            return $this->reputation->standingOf($member);
        }

        return $this->cache->get($this->key($member), function (ItemInterface $item) use ($member): Standing {
            $item->expiresAfter($this->lifetime);

            return $this->reputation->standingOf($member);
        });
    }

    public function forget(string $member): void
    {
        $this->cache?->delete($this->key($member));
    }

    /**
     * The day is part of the key: what a member may still earn today starts again at midnight. The member is hashed, so
     * that no identifier reaches the cache's keys.
     */
    private function key(string $member): string
    {
        $day = $this->clock->now()->setTimezone($this->reputation->rules()->timezone)->format('Y-m-d');

        return 'phil_reputation.'.hash('sha256', $day."\0".$member);
    }
}
