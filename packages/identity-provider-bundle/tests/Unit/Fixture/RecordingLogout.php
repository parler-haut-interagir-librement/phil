<?php

declare(strict_types=1);

namespace Phil\IdentityProviderBundle\Tests\Unit\Fixture;

use Override;
use Phil\IdentityProviderBundle\Application\Contract\LogoutNotifier;

/**
 * A notifier of the back-channel logout that keeps the sessions it would tell the clients of, for the tests.
 */
final class RecordingLogout implements LogoutNotifier
{
    /** @var list<array{string, string, list<string>}> the sessions ended, their account and the clients told */
    public array $ended = [];

    #[Override]
    public function sessionEnded(string $sessionId, string $accountId, array $clientIds): void
    {
        $this->ended[] = [$sessionId, $accountId, $clientIds];
    }
}
