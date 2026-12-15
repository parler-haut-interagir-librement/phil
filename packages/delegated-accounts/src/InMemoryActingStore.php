<?php

declare(strict_types=1);

namespace Phil\DelegatedAccounts;

use Override;
use Phil\DelegatedAccounts\Contract\ActingStore;

/**
 * A store for tests and for a script that runs once and exits.
 */
final class InMemoryActingStore implements ActingStore
{
    /** @var array<string, ActingChain> by session id */
    private array $chains = [];

    #[Override]
    public function load(string $sessionId): ?ActingChain
    {
        return $this->chains[$sessionId] ?? null;
    }

    #[Override]
    public function save(ActingChain $chain): void
    {
        $this->chains[$chain->sessionId] = $chain;
    }

    #[Override]
    public function forget(string $sessionId): void
    {
        unset($this->chains[$sessionId]);
    }
}
