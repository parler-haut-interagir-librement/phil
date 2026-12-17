<?php

declare(strict_types=1);

namespace Phil\ConventionBundle\Tests\Unit\Fixture;

use Closure;
use Override;
use Symfony\Component\Lock\Exception\LockConflictedException;
use Symfony\Component\Lock\Key;
use Symfony\Component\Lock\PersistingStoreInterface;

/**
 * A lock store that writes down, in order, each lock taken, the time it is given, and each released; it grants every
 * lock, but for the first attempts at those it is told to refuse, as if another process held them, and runs what it
 * is told to once a lock is taken, as another process would have done before releasing it.
 */
final class RecordingLockStore implements PersistingStoreInterface
{
    /**
     * @var list<string>
     */
    public array $log = [];

    /**
     * @var array<string, int> the attempts still to refuse, by lock name
     */
    public array $refusals = [];

    /**
     * @var array<string, Closure(): void> by lock name
     */
    public array $whenTaken = [];

    /**
     * @var array<string, true>
     */
    private array $held = [];

    #[Override]
    public function save(Key $key): void
    {
        if (($this->refusals[(string) $key] ?? 0) > 0) {
            --$this->refusals[(string) $key];
            $this->log[] = 'refuse '.$key;

            throw new LockConflictedException();
        }

        $this->log[] = 'take '.$key;
        $this->held[(string) $key] = true;
        ($this->whenTaken[(string) $key] ?? static function (): void {})();
    }

    #[Override]
    public function delete(Key $key): void
    {
        $this->log[] = 'release '.$key;
        unset($this->held[(string) $key]);
    }

    #[Override]
    public function exists(Key $key): bool
    {
        return isset($this->held[(string) $key]);
    }

    #[Override]
    public function putOffExpiration(Key $key, float $ttl): void
    {
        $this->log[] = \sprintf('keep %s %ss', $key, $ttl);
    }
}
