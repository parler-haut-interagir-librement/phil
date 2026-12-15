<?php

declare(strict_types=1);

namespace Phil\DelegatedAccounts\Contract;

/**
 * Told when a session starts or stops acting for an account, so that the application forgets what it cached about
 * the account left: a right withdrawn while the person was elsewhere must be gone when they come back.
 */
interface SwitchListener
{
    public function switched(string $sessionId, string $fromAccountId, string $toAccountId): void;
}
