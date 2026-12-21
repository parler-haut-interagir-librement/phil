<?php

declare(strict_types=1);

namespace Phil\DelegatedAccountsBundle\Tests\Fixtures;

use Override;
use Phil\DelegatedAccounts\Contract\SwitchListener;

/**
 * Keeps each switch it is told of, in order.
 */
final class RecordingSwitchListener implements SwitchListener
{
    /** @var list<array{string, string, string}> */
    public array $switches = [];

    #[Override]
    public function switched(string $sessionId, string $fromAccountId, string $toAccountId): void
    {
        $this->switches[] = [$sessionId, $fromAccountId, $toAccountId];
    }
}
