<?php

declare(strict_types=1);

namespace Phil\OwnershipTransfer\Tests\Unit\Fixture;

use Closure;
use Phil\OwnershipTransfer\Contract\TransactionInterface;

/**
 * Asks what the application sees before and after the work of each transaction.
 */
final class RecordingTransaction implements TransactionInterface
{
    /** @var list<mixed> */
    public array $seen = [];

    /**
     * @param Closure(): mixed $look
     */
    public function __construct(
        private readonly Closure $look,
    ) {
    }

    public function run(callable $work): void
    {
        $this->seen[] = ($this->look)();
        $work();
        $this->seen[] = ($this->look)();
    }
}
