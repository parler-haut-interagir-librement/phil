<?php

declare(strict_types=1);

namespace Phil\IdentityProviderBundle\Infrastructure\Mailer;

use Override;
use Phil\IdentityProviderBundle\Application\Contract\AccountMailer;
use Phil\IdentityProviderBundle\Application\Contract\AfterResponse;
use Phil\IdentityProviderBundle\Domain\Model\Account\Account;
use Phil\IdentityProviderBundle\Domain\Model\Session\AccountSession;
use SensitiveParameter;

/**
 * The messages to an account, rendered and sent once the response is out: a page that sends an email takes as long as
 * one that sends none, so that registering, or asking for a reset or a sign-in link, tells nobody whether the address
 * has an account. Each message leaves in the same process, never through a queue.
 */
final readonly class AfterResponseAccountMailer implements AccountMailer
{
    public function __construct(
        private AccountMailer $mailer,
        private AfterResponse $afterResponse,
    ) {
    }

    #[Override]
    public function sendVerification(Account $account, #[SensitiveParameter] string $url): void
    {
        $this->afterResponse->defer(fn () => $this->mailer->sendVerification($account, $url));
    }

    #[Override]
    public function sendEmailChange(Account $account, #[SensitiveParameter] string $url): void
    {
        $this->afterResponse->defer(fn () => $this->mailer->sendEmailChange($account, $url));
    }

    #[Override]
    public function sendEmailChangeRequested(Account $account): void
    {
        $this->afterResponse->defer(fn () => $this->mailer->sendEmailChangeRequested($account));
    }

    #[Override]
    public function sendCodesLocked(Account $account): void
    {
        $this->afterResponse->defer(fn () => $this->mailer->sendCodesLocked($account));
    }

    #[Override]
    public function sendEmailChanged(Account $account, string $previous): void
    {
        $this->afterResponse->defer(fn () => $this->mailer->sendEmailChanged($account, $previous));
    }

    #[Override]
    public function sendPasswordReset(Account $account, #[SensitiveParameter] string $url): void
    {
        $this->afterResponse->defer(fn () => $this->mailer->sendPasswordReset($account, $url));
    }

    #[Override]
    public function sendLoginLink(Account $account, #[SensitiveParameter] string $url): void
    {
        $this->afterResponse->defer(fn () => $this->mailer->sendLoginLink($account, $url));
    }

    #[Override]
    public function sendRiskySignIn(Account $account, AccountSession $session): void
    {
        $this->afterResponse->defer(fn () => $this->mailer->sendRiskySignIn($account, $session));
    }
}
