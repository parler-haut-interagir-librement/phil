<?php

declare(strict_types=1);

namespace Phil\AccountLifecycle\Tests\Fixtures;

use Phil\AccountLifecycle\Contract\EraserInterface;
use Phil\AccountLifecycle\EraseMode;

/**
 * Keeps the erasures it was asked for, and removes the account from the source as an application would.
 */
final class RecordingEraser implements EraserInterface
{
    /** @var list<array{string, EraseMode}> */
    public array $erased = [];

    public function __construct(
        private readonly ?InMemoryAccountSource $accounts = null,
    ) {
    }

    public function erase(string $accountId, EraseMode $mode): void
    {
        $this->erased[] = [$accountId, $mode];
        $this->accounts?->remove($accountId);
    }
}
