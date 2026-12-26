<?php

declare(strict_types=1);

namespace Phil\IdentityProviderBundle\Application\Contract;

use Phil\IdentityProviderBundle\Domain\Model\Account\Account;
use Phil\IdentityProviderBundle\Domain\Model\Session\AccountSession;

/**
 * The messages an account receives by email: the link that verifies its address, the link that confirms a change of
 * address — sent to the address that waits —, the notices of that change — to the current address when it is asked, to the
 * former one when it is made —, the link that
 * resets its password, the link that signs it in, and the warnings of a risky sign-in and of
 * wrong codes. The bundle's adapter sends them
 * through the Mailer component with its templates; without a mailer, nothing is sent and the events still are.
 */
interface AccountMailer
{
    public function sendVerification(Account $account, string $url): void;

    /**
     * The link that makes the address that waits, `Account::pendingEmail()`, the sign-in address: sent to that address.
     */
    public function sendEmailChange(Account $account, string $url): void;

    /**
     * The notice that a change of the sign-in address was asked: sent to the current address, which still signs in, while
     * its owner can stop it. It does not name the new address, since the current one may never have been verified.
     */
    public function sendEmailChangeRequested(Account $account): void;

    /**
     * The notice that the sign-in address changed: sent to the former address, which no longer receives the links.
     */
    public function sendEmailChanged(Account $account, string $previous): void;

    public function sendPasswordReset(Account $account, string $url): void;

    public function sendLoginLink(Account $account, string $url): void;

    public function sendRiskySignIn(Account $account, AccountSession $session): void;

    /**
     * The warning that too many wrong codes were tried: whoever tries them already passed the first step.
     */
    public function sendCodesLocked(Account $account): void;
}
