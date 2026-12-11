<?php

declare(strict_types=1);

namespace Phil\AccountLifecycle\Tests\Fixtures;

use Phil\AccountLifecycle\Contract\DeactivatorInterface;

/**
 * Keeps the deactivations and reactivations it was asked for, in order.
 */
final class RecordingDeactivator implements DeactivatorInterface
{
    /** @var list<string> */
    public array $calls = [];

    public function deactivate(string $accountId): void
    {
        $this->calls[] = 'deactivate '.$accountId;
    }

    public function reactivate(string $accountId): void
    {
        $this->calls[] = 'reactivate '.$accountId;
    }
}
