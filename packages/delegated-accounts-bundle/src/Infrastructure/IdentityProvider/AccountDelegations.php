<?php

declare(strict_types=1);

namespace Phil\DelegatedAccountsBundle\Infrastructure\IdentityProvider;

use DateTimeImmutable;
use Override;
use Phil\DelegatedAccounts\DelegatedAccounts;
use Phil\IdentityProviderBundle\Application\Contract\Delegations;

/**
 * The `Delegations` port of phil/identity-provider-bundle answered from the delegations: the accounts a session acts
 * for, and whether each link still holds when a token is issued, refreshed, introspected or read by userinfo.
 */
final readonly class AccountDelegations implements Delegations
{
    public function __construct(
        private DelegatedAccounts $accounts,
    ) {
    }

    #[Override]
    public function actingFor(string $accountId, ?string $sessionId): array
    {
        return $this->accounts->actingFor($accountId, $sessionId);
    }

    #[Override]
    public function allows(string $actorId, string $subjectId, DateTimeImmutable $at): bool
    {
        return $this->accounts->allows($actorId, $subjectId, $at);
    }
}
