<?php

declare(strict_types=1);

namespace Phil\IdentityProviderBundle\Infrastructure\Security;

use Phil\IdentityProviderBundle\Application\Accounts;
use Phil\IdentityProviderBundle\Application\AccountUser;
use Phil\IdentityProviderBundle\Infrastructure\Security\Exception\DisabledAccountException;
use Phil\IdentityProviderBundle\Infrastructure\Security\Exception\LockedAccountException;
use Psr\Clock\ClockInterface;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\PasswordHasher\Exception\InvalidPasswordException;
use Symfony\Component\PasswordHasher\Hasher\PasswordHasherFactoryInterface;
use Symfony\Component\Security\Core\Authentication\AuthenticationMethod;
use Symfony\Component\Security\Core\Exception\AuthenticationException;
use Symfony\Component\Security\Core\Exception\BadCredentialsException;
use Symfony\Component\Security\Core\Exception\UserNotFoundException;
use Symfony\Component\Security\Http\Authenticator\Passport\Badge\AuthenticationMethodBadge;
use Symfony\Component\Security\Http\Authenticator\Passport\Badge\BadgeInterface;
use Symfony\Component\Security\Http\Authenticator\Passport\Credentials\PasswordCredentials;
use Symfony\Component\Security\Http\Authenticator\Passport\Passport;
use Symfony\Component\Security\Http\Event\CheckPassportEvent;
use Symfony\Component\Security\Http\Event\LoginFailureEvent;
use Symfony\Component\Security\Http\Event\LoginSuccessEvent;

/**
 * The password sign-ins of any authenticator of the firewall — `form_login`, `json_login`, `http_basic`:
 *
 * - an unknown address has its password hashed by the hasher of `AccountUser`, so that it takes as long to refuse as a
 *   wrong password: Symfony's own `UserNotFoundPasswordCheckListener` asks for the hasher of the provider's user
 *   class, which a provider named by `id` leaves at `PasswordAuthenticatedUserInterface`, configured for no one;
 * - a disabled account has its stored hash checked and the answer thrown away, then is refused as a wrong password
 *   is, before the user checker would refuse it at once: neither the time nor the message tells it from a wrong
 *   password;
 * - before the password is checked, a locked account is refused, so that guessing goes on against nothing: its stored
 *   hash is checked all the same and the answer thrown away, and the refusal is the one of a wrong password, so that
 *   neither the time nor the message tells a guesser that the lock is on — or that the address has an account; the
 *   proof is stated as `pwd` (RFC 8176);
 * - a wrong password counts towards the lock, which `Accounts` sets past the threshold; a refusal of the lock does
 *   not, so that guessing during the lock never lengthens it;
 * - a success clears the count.
 */
final readonly class PasswordSignInListener
{
    public function __construct(
        private Accounts $accounts,
        private ClockInterface $clock,
        private PasswordHasherFactoryInterface $hashers,
    ) {
    }

    /**
     * Above the 257 of Symfony's listener, which then never hashes the same password a second time, and the 256 of the
     * user checker, which would refuse a disabled account without checking its hash.
     */
    #[AsEventListener(event: CheckPassportEvent::class, priority: 258)]
    public function onUnknownAccount(CheckPassportEvent $event): void
    {
        $passport = $event->getPassport();
        $badge = $passport->getBadge(PasswordCredentials::class);

        if (!$badge instanceof PasswordCredentials || $badge->isResolved() || '' === $badge->getPassword()) {
            return;
        }

        try {
            $user = $passport->getUser();
        } catch (UserNotFoundException $userNotFoundException) {
            try {
                $this->hashers->getPasswordHasher(AccountUser::class)->hash($badge->getPassword());
            } catch (InvalidPasswordException) {
                // Too long to hash: the verification of a known account refuses it as fast.
            }

            throw $userNotFoundException;
        }

        if ($user instanceof AccountUser && $user->account->isDisabled()) {
            $this->checkAndForget($user, $badge);

            throw new DisabledAccountException();
        }
    }

    #[AsEventListener(event: CheckPassportEvent::class, priority: 32)]
    public function onCheckPassport(CheckPassportEvent $event): void
    {
        $passport = $event->getPassport();

        if (!$passport->hasBadge(PasswordCredentials::class)) {
            return;
        }

        $user = $passport->getUser();

        if ($user instanceof AccountUser && $user->account->isLocked($this->clock->now())) {
            $this->checkAndForget($user, $passport->getBadge(PasswordCredentials::class));

            throw new LockedAccountException();
        }

        if (!$passport->hasBadge(AuthenticationMethodBadge::class)) {
            $passport->addBadge(new AuthenticationMethodBadge(AuthenticationMethod::PASSWORD));
        }
    }

    #[AsEventListener(event: LoginFailureEvent::class)]
    public function onLoginFailure(LoginFailureEvent $event): void
    {
        $user = $this->passwordUser($event->getPassport());

        $exception = $event->getException();

        if ($user instanceof AccountUser && $exception instanceof BadCredentialsException && !$exception instanceof LockedAccountException && !$exception instanceof DisabledAccountException) {
            $this->accounts->recordFailedSignIn($user->account);
        }
    }

    #[AsEventListener(event: LoginSuccessEvent::class)]
    public function onLoginSuccess(LoginSuccessEvent $event): void
    {
        $user = $event->getUser();

        if ($user instanceof AccountUser && $event->getPassport()->hasBadge(PasswordCredentials::class)) {
            $this->accounts->recordSignIn($user->account);
        }
    }

    /**
     * The work of `CheckCredentialsListener` on a wrong password, without its answer: the stored hash checked, or the
     * password hashed when the account has none.
     */
    private function checkAndForget(AccountUser $user, ?BadgeInterface $badge): void
    {
        if (!$badge instanceof PasswordCredentials || $badge->isResolved() || '' === $badge->getPassword()) {
            return;
        }

        $hasher = $this->hashers->getPasswordHasher($user);
        $hash = $user->getPassword();

        try {
            if (null === $hash) {
                $hasher->hash($badge->getPassword());
            } else {
                $hasher->verify($hash, $badge->getPassword());
            }
        } catch (InvalidPasswordException) {
            // Too long to hash: a wrong password of that length is refused as fast.
        }
    }

    private function passwordUser(?Passport $passport): ?AccountUser
    {
        if (!$passport instanceof Passport || !$passport->hasBadge(PasswordCredentials::class)) {
            return null;
        }

        try {
            $user = $passport->getUser();
        } catch (AuthenticationException) {
            return null;
        }

        return $user instanceof AccountUser ? $user : null;
    }
}
