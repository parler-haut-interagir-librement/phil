<?php

declare(strict_types=1);

namespace Phil\DelegatedAccounts\Contract;

use Phil\DelegatedAccounts\ActingChain;

/**
 * The accounts each session acts for, kept beside the session: in the session itself, or in a table keyed by its id.
 */
interface ActingStore
{
    public function load(string $sessionId): ?ActingChain;

    public function save(ActingChain $chain): void;

    public function forget(string $sessionId): void;
}
