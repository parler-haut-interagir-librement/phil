<?php

declare(strict_types=1);

namespace Phil\AccountLifecycle\Contract;

use Phil\AccountLifecycle\AccountSnapshot;

/**
 * Keeps an account out of the lifecycle however long it stays inactive: a service account, an administrator, a paying
 * account. An exemption that starts reactivates a warned account.
 */
interface ExemptionRuleInterface
{
    public function exempts(AccountSnapshot $account): bool;
}
