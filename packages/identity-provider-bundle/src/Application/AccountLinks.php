<?php

declare(strict_types=1);

namespace Phil\IdentityProviderBundle\Application;

use Closure;
use Phil\Ddd\Exception\InvalidValue;
use Phil\IdentityProviderBundle\Application\Contract\AccountMailer;
use Phil\IdentityProviderBundle\Application\Contract\AfterResponse;
use Phil\IdentityProviderBundle\Application\Contract\LinkOrigin;
use Phil\IdentityProviderBundle\Application\Contract\Transactions;
use Phil\IdentityProviderBundle\Application\Event\IdentityEventType;
use Phil\IdentityProviderBundle\Domain\Contract\AccountRepository;
use Phil\IdentityProviderBundle\Domain\Model\Account\Account;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

/**
 * The links sent by email to verify an address, to confirm a change of address and to reset a password: signed by
 * `SignedLinks`, absolute, carrying the account identifier, the expiry and the signature, never the address. The link
 * that confirms a change goes to the address that waits; once it is followed, a notice goes to the former address. A
 * reset asked for an unknown address sends nothing and answers the same, so that the form tells nobody who has an
 * account; with `AfterResponse`, the address is looked up, and the link signed and sent, once the response is out, so
 * that the page also answers in the same time. Each link is put on the canonical origin by `LinkOrigin`, never on the
 * host the request named.
 *
 * In the stored mode of `SignedLinks`, a link is consumed when it is used, and `revoke()` ends the links of an account
 * still out, as after a doubt about its mailbox.
 */
final readonly class AccountLinks
{
    public const string VERIFY_ROUTE = 'phil_identity_provider_verify_email';

    public const string RESET_ROUTE = 'phil_identity_provider_reset_password';

    public const string CHANGE_ROUTE = 'phil_identity_provider_confirm_email';

    public function __construct(
        private SignedLinks $links,
        private UrlGeneratorInterface $urls,
        private AccountRepository $accounts,
        private Journal $journal,
        private ?AccountMailer $mailer = null,
        private ?LinkOrigin $origin = null,
        private ?Transactions $transactions = null,
        private ?AfterResponse $afterResponse = null,
    ) {
    }

    public function verificationUrl(Account $account): string
    {
        return $this->absolute(self::VERIFY_ROUTE, ['account' => $account->id()] + $this->links->sign(SignedLinks::VERIFY, $account));
    }

    public function sendVerification(Account $account): void
    {
        if (!$account->isEmailVerified()) {
            $this->mailer?->sendVerification($account, $this->verificationUrl($account));
        }
    }

    /**
     * The link that confirms the change of address that waits, sent to that address; nothing when no change waits.
     */
    public function sendEmailChange(Account $account): void
    {
        if (null !== $account->pendingEmail()) {
            $url = $this->absolute(self::CHANGE_ROUTE, ['account' => $account->id()] + $this->links->sign(SignedLinks::CHANGE, $account));
            $this->mailer?->sendEmailChange($account, $url);
        }
    }

    /**
     * The notice to the current address that a change of the sign-in address was asked.
     */
    public function sendEmailChangeRequested(Account $account): void
    {
        $this->mailer?->sendEmailChangeRequested($account);
    }

    /**
     * The notice to the former address that the sign-in address changed.
     */
    public function sendEmailChanged(Account $account, string $previous): void
    {
        $this->mailer?->sendEmailChanged($account, $previous);
    }

    public function requestPasswordReset(string $email): void
    {
        if ($this->afterResponse instanceof AfterResponse) {
            $this->afterResponse->defer(fn () => $this->sendPasswordReset($email));
        } else {
            $this->sendPasswordReset($email);
        }
    }

    private function sendPasswordReset(string $email): void
    {
        try {
            $account = $this->accounts->findByEmail(Account::normalizeEmail($email));
        } catch (InvalidValue) {
            return;
        }

        if (!$account instanceof Account || $account->isDisabled()) {
            return;
        }

        $url = $this->absolute(self::RESET_ROUTE, ['account' => $account->id()] + $this->links->sign(SignedLinks::RESET, $account));
        $this->mailer?->sendPasswordReset($account, $url);
        $this->journal->record(IdentityEventType::PasswordResetRequested, $account->id());
    }

    /**
     * The account a link of the purpose was signed for, null when it expired, was used, or was never signed.
     */
    public function account(string $purpose, string $accountId, int $expires, string $signature): ?Account
    {
        $account = $this->accounts->get($accountId);

        return $account instanceof Account && !$account->isDisabled() && $this->links->verify($purpose, $account, $expires, $signature) ? $account : null;
    }

    /**
     * Uses a link up, once; true in the signed mode, where the change the link leads to ends it. The change the link
     * leads to, when given, runs after it in the same transaction: when it throws, the link is back and works again.
     *
     * @param ?Closure(): void $change
     */
    public function consume(string $signature, ?Closure $change = null): bool
    {
        $work = function () use ($signature, $change): bool {
            if (!$this->links->consume($signature)) {
                return false;
            }

            if ($change instanceof Closure) {
                $change();
            }

            return true;
        };

        return $this->transactions instanceof Transactions ? $this->transactions->run($work) : $work();
    }

    /**
     * Revokes the links of the account still out, of one purpose or all of them.
     *
     * @return int how many were revoked, always 0 in the signed mode
     */
    public function revoke(Account $account, ?string $purpose = null): int
    {
        $revoked = $this->links->revoke($account, $purpose);

        if ($revoked > 0) {
            $this->journal->record(IdentityEventType::LinksRevoked, $account->id(), ['purpose' => $purpose, 'count' => $revoked]);
        }

        return $revoked;
    }

    /**
     * @param array<string, int|string> $parameters
     */
    private function absolute(string $route, array $parameters): string
    {
        $generate = fn (): string => $this->urls->generate($route, $parameters, UrlGeneratorInterface::ABSOLUTE_URL);

        return $this->origin?->link($generate) ?? $generate();
    }
}
