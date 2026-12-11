<?php

declare(strict_types=1);

namespace Phil\AccountLifecycle\Contract;

use Phil\AccountLifecycle\EraseMode;

/**
 * Erases an account at the end of its notice: where the erasers of the application's personal data plug in.
 *
 * Erasing an account already erased does nothing: when the state cannot be removed after the erasure, the next run
 * erases it again.
 */
interface EraserInterface
{
    public function erase(string $accountId, EraseMode $mode): void;
}
