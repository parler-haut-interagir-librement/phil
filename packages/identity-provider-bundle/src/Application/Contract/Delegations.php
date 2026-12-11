<?php

declare(strict_types=1);

namespace Phil\IdentityProviderBundle\Application\Contract;

use DateTimeImmutable;

/**
 * Who may act for whom, kept by the application — such as `phil/delegated-accounts` —: the provider asks it which
 * account the signed-in person acts for when it issues a code, and again whether each delegation still holds whenever
 * a token is issued, refreshed, introspected or read by userinfo. Without a service implementing it, nobody acts for
 * anybody, and a token that names an actor is refused.
 */
interface Delegations
{
    /**
     * The accounts the person acts for in the session, in the order they were taken: the account the signed-in
     * account acts for first, the account the tokens are about last; empty when the person acts for themself.
     *
     * @return list<string>
     */
    public function actingFor(string $accountId, ?string $sessionId): array;

    /**
     * Whether the actor may act for the subject at that moment: a delegation that ended, or starts later, does not.
     */
    public function allows(string $actorId, string $subjectId, DateTimeImmutable $at): bool;
}
