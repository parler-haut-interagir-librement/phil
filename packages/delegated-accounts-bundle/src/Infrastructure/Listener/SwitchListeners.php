<?php

declare(strict_types=1);

namespace Phil\DelegatedAccountsBundle\Infrastructure\Listener;

use Override;
use Phil\DelegatedAccounts\Contract\SwitchListener;

/**
 * Every `SwitchListener` service of the application, told in turn: the library takes one.
 */
final readonly class SwitchListeners implements SwitchListener
{
    /**
     * @param iterable<SwitchListener> $listeners
     */
    public function __construct(
        private iterable $listeners,
    ) {
    }

    #[Override]
    public function switched(string $sessionId, string $fromAccountId, string $toAccountId): void
    {
        foreach ($this->listeners as $listener) {
            $listener->switched($sessionId, $fromAccountId, $toAccountId);
        }
    }
}
