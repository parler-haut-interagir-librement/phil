<?php

declare(strict_types=1);

namespace Phil\AccountLifecycle\Tests\Fixtures;

use Phil\AccountLifecycle\Contract\EraserInterface;
use Phil\AccountLifecycle\EraseMode;
use RuntimeException;

/**
 * Keeps the erasures it was asked for, and removes the account from the source as an application would; fails for
 * the accounts named.
 */
final class RecordingEraser implements EraserInterface
{
    /** @var list<array{string, EraseMode}> */
    public array $erased = [];

    /** @var list<string> */
    public array $failFor = [];

    public function __construct(
        private readonly ?InMemoryAccountSource $accounts = null,
    ) {
    }

    public function erase(string $accountId, EraseMode $mode): void
    {
        if (\in_array($accountId, $this->failFor, true)) {
            throw new RuntimeException('The erasure was interrupted.');
        }

        $this->erased[] = [$accountId, $mode];
        $this->accounts?->remove($accountId);
    }
}
