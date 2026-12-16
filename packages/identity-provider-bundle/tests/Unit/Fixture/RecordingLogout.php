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

    /** @var list<array<string, array{string, list<string>}>> the accounts acted for, by client, of each session ended */
    public array $acting = [];

    #[Override]
    public function sessionEnded(string $sessionId, string $accountId, array $clientIds, array $acting = []): void
    {
        $this->ended[] = [$sessionId, $accountId, $clientIds];
        $this->acting[] = $acting;
    }
}
