<?php

declare(strict_types=1);

namespace Phil\WebauthnStepUp\Tests\Support;

use Override;
use Symfony\Component\Lock\Exception\LockConflictedException;
use Symfony\Component\Lock\Key;
use Symfony\Component\Lock\PersistingStoreInterface;

/**
 * A lock store that writes down, in order, each lock taken, kept and released, with the store calls the test adds to
 * the same log; it grants every lock but the first attempts it is told to refuse, as if another process held them.
 */
final class RecordingLockStore implements PersistingStoreInterface
{
    /** @var list<string> */
    public array $log = [];

    /** @var array<string, int> the attempts still to refuse, by lock name */
    public array $refusals = [];

    /** @var array<string, true> */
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
