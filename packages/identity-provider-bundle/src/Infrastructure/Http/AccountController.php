<?php

declare(strict_types=1);

namespace Phil\IdentityProviderBundle\Infrastructure\Http;

use Phil\IdentityProviderBundle\Application\AccountLinks;
use Phil\IdentityProviderBundle\Application\Accounts;
use Phil\IdentityProviderBundle\Application\Exception\Refused;
use Phil\IdentityProviderBundle\Application\Modules;
use Phil\IdentityProviderBundle\Application\Passkeys;
use Phil\IdentityProviderBundle\Application\PasskeySignals;
use Phil\IdentityProviderBundle\Application\SignedLinks;
use Phil\IdentityProviderBundle\Application\SignInMethods;
use Phil\IdentityProviderBundle\Domain\Model\Account\Account;
use Phil\IdentityProviderBundle\Infrastructure\Abuse\AbuseReports;
use Phil\IdentityProviderBundle\Infrastructure\Security\RegistrationRateLimiter;
use Phil\IdentityProviderBundle\Infrastructure\Security\SessionListener;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * The pages of accounts: registration, the link that verifies an address, the forgotten password and its reset, and
 * the account page with the name, the address and the password. Changing the address or the password needs a recent
 * proof of the account's strongest method. A new address waits until the link sent to it is followed: only then does
 * it become the sign-in address, a notice goes to the former one, and the page shown carries the signals of the
 * passkeys when the account signed in on the browser is the one that changed.
 *
 * With `RegistrationRateLimiter`, registration is counted per client and per address typed, a refusal answering
 * `429` with the form, and a verification email goes to an address once in each delay: one asked for again too soon is
 * not sent, and the page answers as if it were. A refused registration is reported to the channel of abuse, with
 * `AbuseReports`.
 *
 * With `Passkeys`, the account page shown after a change — `saved` or `sent` — carries the signals of
 * `Passkeys::signals()` when the account has a passkey, so that the browser's passkey provider shows the new name or
 * address.
 */
final readonly class AccountController
{
    public const string REGISTER = 'phil_identity_provider_register';

    public const string ACCOUNT = 'phil_identity_provider_account';

    public function __construct(
        private Pages $pages,
        private Accounts $accounts,
        private AccountLinks $links,
        private Modules $modules,
        private bool $registration = true,
        private ?RegistrationRateLimiter $limiter = null,
        private ?Passkeys $passkeys = null,
        private ?AbuseReports $abuse = null,
        private ?SignInMethods $methods = null,
    ) {
    }

    public function register(Request $request): Response
    {
        if (!$this->registration) {
            throw new NotFoundHttpException('Registration is closed.');
        }

        $errors = [];
        $email = '';

        if ($request->isMethod('POST')) {
            $this->pages->checkCsrf($request);
            $email = $request->request->getString('email');

            if ($this->limiter instanceof RegistrationRateLimiter && !$this->limiter->allowsRegistration($request, $email)) {
                $this->abuse?->registrationLimited($request);

                return $this->pages->render('account/register', ['errors' => ['registration.too_many'], 'email' => $email, 'password' => $this->modules->has(Modules::PASSWORD)], Response::HTTP_TOO_MANY_REQUESTS);
            }

            try {
                $this->accounts->registerAfterResponse($email, $this->modules->has(Modules::PASSWORD) ? $request->request->getString('password') : null, $request->request->getString('name'), $this->sendVerification(...));

                return $this->pages->render('account/registered', ['email' => $email]);
            } catch (Refused $refused) {
                $errors = $refused->reasons;
            }
        }

        return $this->pages->render('account/register', ['errors' => $errors, 'email' => $email, 'password' => $this->modules->has(Modules::PASSWORD)], [] === $errors ? Response::HTTP_OK : Response::HTTP_UNPROCESSABLE_ENTITY);
    }

    /**
     * The link of the email shows a page that asks to confirm; the address is verified by the form it posts. Opening the
     * link, as the scanners of mail services do, changes nothing.
     */
    public function verifyEmail(Request $request): Response
    {
        $parameters = $request->isMethod('POST') ? $request->request : $request->query;
        $id = $parameters->getString('account');
        $expires = $parameters->getInt('expires');
        $signature = $parameters->getString('signature');
        $account = $this->links->account(SignedLinks::VERIFY, $id, $expires, $signature);

        if (!$account instanceof Account) {
            return $this->pages->render('account/link_invalid', [], Response::HTTP_GONE);
        }

        if (!$request->isMethod('POST')) {
            return $this->pages->render('account/verify', ['link' => ['account' => $id, 'expires' => $expires, 'signature' => $signature]]);
        }

        $this->pages->checkCsrf($request);

        // The link is used up and the address verified in one transaction: a failed write leaves the link working.
        if (!$this->links->consume($signature, fn () => $this->accounts->verifyEmail($account))) {
            return $this->pages->render('account/link_invalid', [], Response::HTTP_GONE);
        }

        return $this->pages->render('account/verified');
    }

    /**
     * The link that confirms a change of address shows a page that asks to confirm; the address that waits becomes the
     * sign-in address by the form it posts, and the former address receives a notice. Opening the link changes nothing.
     */
    public function confirmEmail(Request $request): Response
    {
        $parameters = $request->isMethod('POST') ? $request->request : $request->query;
        $id = $parameters->getString('account');
        $expires = $parameters->getInt('expires');
        $signature = $parameters->getString('signature');
        $account = $this->links->account(SignedLinks::CHANGE, $id, $expires, $signature);
        $pending = $account?->pendingEmail();

        if (!$account instanceof Account || null === $pending) {
            return $this->pages->render('account/link_invalid', [], Response::HTTP_GONE);
        }

        if (!$request->isMethod('POST')) {
            return $this->pages->render('account/confirm_email', ['email' => $pending, 'link' => ['account' => $id, 'expires' => $expires, 'signature' => $signature]]);
        }

        $this->pages->checkCsrf($request);
        $previous = null;

        try {
            // The link is used up and the address changed in one transaction: a failed write leaves the link working.
            $consumed = $this->links->consume($signature, function () use ($account, &$previous): void {
                $previous = $this->accounts->confirmEmailChange($account);
            });
        } catch (Refused $refused) {
            return $this->pages->render('account/link_invalid', ['errors' => $refused->reasons], Response::HTTP_CONFLICT);
        }

        if (!$consumed || null === $previous) {
            return $this->pages->render('account/link_invalid', [], Response::HTTP_GONE);
        }

        $this->links->sendEmailChanged($account, $previous);
        $signals = $this->pages->account()?->id() === $account->id() ? $this->passkeys?->signals($account) : null;

        return $this->pages->render('account/email_changed', [
            'passkey_signals' => $signals instanceof PasskeySignals && [] !== $signals->credentialIds ? $signals : null,
        ]);
    }

    public function resendVerification(Request $request): RedirectResponse
    {
        $this->pages->checkCsrf($request);
        $account = $this->pages->requireAccount();
        $this->sendVerification($account);
        $this->sendEmailChange($account);

        return $this->pages->redirect(self::ACCOUNT, ['sent' => 1]);
    }

    public function forgotPassword(Request $request): Response
    {
        if ($request->isMethod('POST')) {
            $this->pages->checkCsrf($request);
            $this->links->requestPasswordReset($request->request->getString('email'));

            return $this->pages->render('account/reset_sent');
        }

        return $this->pages->render('account/forgot');
    }

    public function resetPassword(Request $request): Response
    {
        $parameters = $request->isMethod('POST') ? $request->request : $request->query;
        $id = $parameters->getString('account');
        $expires = $parameters->getInt('expires');
        $signature = $parameters->getString('signature');
        $account = $this->links->account(SignedLinks::RESET, $id, $expires, $signature);

        if (!$account instanceof Account) {
            return $this->pages->render('account/link_invalid', [], Response::HTTP_GONE);
        }

        $errors = [];

        if ($request->isMethod('POST')) {
            $this->pages->checkCsrf($request);
            $firstProof = !$account->isEmailVerified();

            try {
                if (!$this->accounts->resetPassword($account, $request->request->getString('password'))) {
                    return $this->pages->render('account/link_invalid', [], Response::HTTP_GONE);
                }

                $this->links->revoke($account, SignedLinks::RESET);
                $this->links->revoke($account, SignedLinks::CHANGE);

                return $this->pages->render('account/reset_done', ['first_proof' => $firstProof, 'remaining' => $this->remainingMethods($account)]);
            } catch (Refused $refused) {
                $errors = $refused->reasons;
            }
        }

        return $this->pages->render('account/reset', ['errors' => $errors, 'link' => ['account' => $id, 'expires' => $expires, 'signature' => $signature]], [] === $errors ? Response::HTTP_OK : Response::HTTP_UNPROCESSABLE_ENTITY);
    }

    public function account(Request $request): Response
    {
        $account = $this->pages->requireAccount();
        $sent = $request->query->has('sent');
        $saved = $request->query->has('saved');
        $signals = ($sent || $saved) ? $this->passkeys?->signals($account) : null;

        return $this->pages->render('account/account', [
            'modules' => $this->modules->enabled(),
            'sent' => $sent,
            'saved' => $saved,
            'passkey_signals' => $signals instanceof PasskeySignals && [] !== $signals->credentialIds ? $signals : null,
            'errors' => [],
        ]);
    }

    public function updateProfile(Request $request): Response
    {
        $account = $this->pages->requireAccount();
        $this->pages->checkCsrf($request);

        try {
            $this->accounts->rename($account, $request->request->getString('name'));
        } catch (Refused $refused) {
            return $this->pages->render('account/account', ['modules' => $this->modules->enabled(), 'sent' => false, 'saved' => false, 'errors' => $refused->reasons], Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        return $this->pages->redirect(self::ACCOUNT, ['saved' => 1]);
    }

    public function changeEmail(Request $request): Response
    {
        $account = $this->pages->requireStepUp();
        $this->pages->checkCsrf($request);

        try {
            if ($this->accounts->changeEmail($account, $request->request->getString('email'))) {
                $this->links->sendEmailChangeRequested($account);
                $this->sendEmailChange($account);
            }
        } catch (Refused $refused) {
            return $this->pages->render('account/account', ['modules' => $this->modules->enabled(), 'sent' => false, 'saved' => false, 'errors' => $refused->reasons], Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        return $this->pages->redirect(self::ACCOUNT, ['sent' => 1]);
    }

    public function changePassword(Request $request): Response
    {
        $account = $this->pages->requireStepUp();
        $this->pages->checkCsrf($request);

        try {
            $this->accounts->changePassword($account, $request->request->getString('password'), keepSession: SessionListener::id($request));
            $this->links->revoke($account, SignedLinks::CHANGE);
        } catch (Refused $refused) {
            return $this->pages->render('account/account', ['modules' => $this->modules->enabled(), 'sent' => false, 'saved' => false, 'errors' => $refused->reasons], Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        return $this->pages->redirect(self::ACCOUNT, ['saved' => 1]);
    }

    /**
     * What still opens the account after a reset, for its owner to remove what is not theirs.
     *
     * @return array<string, int>
     */
    private function remainingMethods(Account $account): array
    {
        $phone = $this->accounts->get($account->id())?->phone();

        return ($this->methods?->countOf($account->id()) ?? []) + (null === $phone ? [] : ['phone' => 1]);
    }

    /**
     * The verification email, unless one went to the address less than `resend_delay` ago.
     */
    private function sendVerification(Account $account): void
    {
        if ($account->isEmailVerified()) {
            return;
        }

        if (!$this->limiter instanceof RegistrationRateLimiter || $this->limiter->allowsVerificationEmail($account->email())) {
            $this->links->sendVerification($account);
        }
    }

    /**
     * The link that confirms the change of address that waits, unless one went to that address less than
     * `resend_delay` ago.
     */
    private function sendEmailChange(Account $account): void
    {
        $pending = $account->pendingEmail();

        if (null !== $pending && (!$this->limiter instanceof RegistrationRateLimiter || $this->limiter->allowsVerificationEmail($pending))) {
            $this->links->sendEmailChange($account);
        }
    }
}
