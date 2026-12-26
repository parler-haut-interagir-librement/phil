<?php

declare(strict_types=1);

namespace Phil\IdentityProviderBundle\Domain\Contract;

use DateTimeImmutable;
use Phil\IdentityProviderBundle\Domain\Model\Session\AccountSession;

/**
 * The signed-in sessions of the accounts.
 */
interface AccountSessionRepository
{
    public function get(string $id): ?AccountSession;

    /**
     * @return list<AccountSession> the sessions not closed, the last seen first
     */
    public function openFor(string $accountId): array;

    /**
     * Whether the account has signed in before, on any device.
     */
    public function hasAny(string $accountId): bool;

    /**
     * Whether the account has signed in on this device before.
     */
    public function knowsDevice(string $accountId, string $device): bool;

    /**
     * @return list<AccountSession> every session of the account, closed or not, the first opened first
     */
    public function forAccount(string $accountId): array;

    public function save(AccountSession ...$sessions): void;

    /**
     * Removes every session of the account, as its erasure asks once they are closed.
     *
     * @return int the sessions removed
     */
    public function forget(string $accountId): int;

    /**
     * Removes the sessions closed before the date, and those still open last seen before it. A session closed since stays:
     * it says that its device is known.
     *
     * @return int the sessions removed
     */
    public function purge(DateTimeImmutable $before): int;
}
