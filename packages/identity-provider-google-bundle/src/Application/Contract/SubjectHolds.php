<?php

declare(strict_types=1);

namespace Phil\IdentityProviderGoogleBundle\Application\Contract;

use Phil\IdentityProviderGoogleBundle\Application\Exception\StateNotKept;

/**
 * The subjects of a provider that may not sign in for now: an account the provider disabled because it was hijacked,
 * until the provider enables it again. A store that forgets — a cache pool that evicts — lets a held subject in again,
 * so the store is durable. A hold or a release that is not written throws, so that the event is not acknowledged.
 */
interface SubjectHolds
{
    /**
     * @throws StateNotKept when the hold was not written
     */
    public function hold(string $provider, string $subject): void;

    /**
     * @throws StateNotKept when the release was not written
     */
    public function release(string $provider, string $subject): void;

    public function isHeld(string $provider, string $subject): bool;
}
