<?php

declare(strict_types=1);

namespace Phil\GuardianConsentBundle\Tests\Unit\Support;

use Closure;
use Override;
use Phil\GuardianConsent\Contract\Transactions;

/**
 * Runs the work as it comes, counting the transactions asked.
 */
final class CountingTransactions implements Transactions
{
    public int $runs = 0;

    #[Override]
    public function run(Closure $work): mixed
    {
        ++$this->runs;

        return $work();
    }
}
