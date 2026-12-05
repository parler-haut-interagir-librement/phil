<?php

declare(strict_types=1);

namespace Phil\IdentityProviderAppleBundle\Application;

use Phil\IdentityProviderBundle\Application\Sessions;
use Phil\IdentityProviderBundle\Domain\Contract\AccountRepository;
use Phil\IdentityProviderBundle\Domain\Contract\LinkedIdentityRepository;
use Phil\IdentityProviderBundle\Domain\Model\Account\Account;
use Phil\IdentityProviderBundle\Domain\Model\External\LinkedIdentity;

/**
 * The account an Apple ID is linked to, the closing of its sessions through the bundle's `Sessions` — which revokes the
 * tokens the bundle issued in them —, and the removal of the link. Without the bundle's `sessions` module, nothing is
 * closed.
 */
final readonly class LinkedSessions
{
    public function __construct(
        private LinkedIdentityRepository $identities,
        private AccountRepository $accounts,
        private ?Sessions $sessions = null,
    ) {
    }

    /**
     * The identifier of the account the subject is linked to; null when it is linked to none.
     */
    public function accountOf(string $subject): ?string
    {
        $linked = $this->identities->find(AppleSettings::NAME, $subject);

        return $linked instanceof LinkedIdentity ? $linked->accountId() : null;
    }

    /**
     * @return int the sessions closed
     */
    public function close(string $accountId): int
    {
        $account = $this->accounts->get($accountId);

        return $account instanceof Account && $this->sessions instanceof Sessions ? $this->sessions->closeAll($account) : 0;
    }

    /**
     * Removes the link of the subject to its account; the account stays, with its other ways to sign in.
     *
     * @return bool whether a link was removed
     */
    public function unlink(string $subject): bool
    {
        $linked = $this->identities->find(AppleSettings::NAME, $subject);

        if (!$linked instanceof LinkedIdentity) {
            return false;
        }

        $this->identities->remove($linked);

        return true;
    }
}
