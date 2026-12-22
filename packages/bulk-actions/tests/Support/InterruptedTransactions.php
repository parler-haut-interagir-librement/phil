<?php

declare(strict_types=1);

namespace Phil\BulkActions\Tests\Support;

use Closure;
use Phil\BulkActions\Contract\Transactions;

/**
 * Transactions that let another worker act just before the one of the rank given starts.
 */
final class InterruptedTransactions implements Transactions
{
    private int $started = 0;

    /**
     * @param Closure(): void $otherWorker
     */
    public function __construct(private readonly Transactions $inner, private readonly int $rank, private readonly Closure $otherWorker)
    {
    }

    public function run(Closure $work): void
    {
        if (++$this->started === $this->rank) {
            ($this->otherWorker)();
        }

        $this->inner->run($work);
    }
}
