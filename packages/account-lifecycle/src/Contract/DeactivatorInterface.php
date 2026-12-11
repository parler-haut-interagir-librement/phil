<?php

declare(strict_types=1);

namespace Phil\AccountLifecycle\Contract;

/**
 * Deactivates an account before the end of its notice — it can no longer sign in, the fields it no longer needs may be
 * emptied —, and reactivates it. Both do nothing on an account already in that state.
 */
interface DeactivatorInterface
{
    public function deactivate(string $accountId): void;

    public function reactivate(string $accountId): void;
}
