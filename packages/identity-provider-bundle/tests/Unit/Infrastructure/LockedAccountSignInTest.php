<?php

declare(strict_types=1);

namespace Phil\IdentityProviderBundle\Tests\Unit\Infrastructure;

use Override;
use Phil\IdentityProviderBundle\Application\AccountUser;
use Phil\IdentityProviderBundle\Domain\Model\Account\Account;
use Phil\IdentityProviderBundle\Infrastructure\Security\AccountUserProvider;
use Phil\IdentityProviderBundle\Infrastructure\Security\Exception\DisabledAccountException;
use Phil\IdentityProviderBundle\Infrastructure\Security\Exception\LockedAccountException;
use Phil\IdentityProviderBundle\Infrastructure\Security\PasswordSignInListener;
use Phil\IdentityProviderBundle\Tests\Unit\Fixture\CountingHasher;
use Phil\IdentityProviderBundle\Tests\Unit\Fixture\Services;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\PasswordHasher\PasswordHasherInterface;
use Symfony\Component\Security\Core\Exception\AuthenticationException;
use Symfony\Component\Security\Core\Exception\BadCredentialsException;
use Symfony\Component\Security\Http\Authenticator\AuthenticatorInterface;
use Symfony\Component\Security\Http\Authenticator\Passport\Badge\AuthenticationMethodBadge;
use Symfony\Component\Security\Http\Authenticator\Passport\Badge\UserBadge;
use Symfony\Component\Security\Http\Authenticator\Passport\Credentials\CustomCredentials;
use Symfony\Component\Security\Http\Authenticator\Passport\Credentials\PasswordCredentials;
use Symfony\Component\Security\Http\Authenticator\Passport\Passport;
use Symfony\Component\Security\Http\Event\CheckPassportEvent;
use Symfony\Component\Security\Http\Event\LoginFailureEvent;
use Symfony\Component\Security\Http\EventListener\CheckCredentialsListener;

#[CoversClass(PasswordSignInListener::class)]
#[CoversClass(LockedAccountException::class)]
final class LockedAccountSignInTest extends TestCase
{
    private Services $services;

    private CountingHasher $hasher;

    private PasswordSignInListener $listener;

    #[Override]
    protected function setUp(): void
    {
        $this->services = new Services();
        $this->hasher = new CountingHasher();
        $this->listener = new PasswordSignInListener($this->services->accounts(), $this->services->clock, $this->hasher->factory(AccountUser::class));
    }

    public function testTheRightPasswordOfALockedAccountIsCheckedThenRefusedAsAWrongOne(): void
    {
        $this->locked($this->services->account());

        $refusal = $this->refusal(new PasswordCredentials(Services::STRONG));

        self::assertInstanceOf(BadCredentialsException::class, $refusal);
        self::assertSame(new BadCredentialsException('The presented password is invalid.')->getMessageKey(), $refusal->getMessageKey());
        self::assertSame([[Services::STRONG, Services::STRONG]], $this->hasher->verified, 'the stored hash is checked, as for a wrong password');
        self::assertSame([], $this->hasher->hashed);
    }

    public function testALockedAccountWithoutPasswordHasThePasswordHashed(): void
    {
        $this->locked($this->services->account(password: null));

        $this->refusal(new PasswordCredentials('guess'));

        self::assertSame(['guess'], $this->hasher->hashed);
        self::assertSame([], $this->hasher->verified);
    }

    public function testATooLongPasswordOfALockedAccountWithoutPasswordIsStillRefused(): void
    {
        $this->locked($this->services->account(password: null));

        $this->refusal(new PasswordCredentials(str_repeat('a', PasswordHasherInterface::MAX_PASSWORD_LENGTH + 1)));

        self::assertSame([], $this->hasher->hashed);
    }

    public function testNothingIsCheckedWithoutAPasswordToCheck(): void
    {
        $this->locked($this->services->account());
        $this->refusal(new PasswordCredentials(''));

        $resolved = $this->event(new PasswordCredentials(Services::STRONG));
        new CheckCredentialsListener($this->hasher->factory(AccountUser::class))->checkPassport($resolved);
        self::assertCount(1, $this->hasher->verified);

        try {
            $this->listener->onCheckPassport($resolved);
            self::fail('A locked account is refused, its credentials checked already or not.');
        } catch (LockedAccountException) {
        }

        self::assertCount(1, $this->hasher->verified, 'credentials checked already are not checked again');
        self::assertSame([], $this->hasher->hashed);
    }

    public function testAnAccountNotLockedIsLeftToTheCheckOfCredentials(): void
    {
        $this->services->account();
        $event = $this->event(new PasswordCredentials(Services::STRONG));

        $this->listener->onCheckPassport($event);

        self::assertTrue($event->getPassport()->hasBadge(AuthenticationMethodBadge::class));
        self::assertSame([], $this->hasher->verified);
    }

    public function testARefusalOfTheLockDoesNotCountTowardsIt(): void
    {
        $account = $this->locked($this->services->account());
        $passport = $this->event(new PasswordCredentials('guess'))->getPassport();

        $this->listener->onLoginFailure($this->failure(new LockedAccountException(), $passport));
        self::assertSame(5, $this->failures($account));

        $this->listener->onLoginFailure($this->failure(new DisabledAccountException(), $passport));
        self::assertSame(5, $this->failures($account), 'nor does the refusal of a disabled account');

        $this->listener->onLoginFailure($this->failure(new BadCredentialsException(), $passport));
        self::assertSame(6, $this->failures($account), 'a wrong password still counts');
    }

    public function testOnlyAWrongPasswordCounts(): void
    {
        $account = $this->services->account();
        $password = $this->event(new PasswordCredentials('guess'))->getPassport();
        $code = new Passport(new UserBadge('ada@example.com', new AccountUserProvider($this->services->accounts)->loadUserByIdentifier(...)), new CustomCredentials(static fn (): bool => false, 'code'));

        $this->listener->onLoginFailure($this->failure(new AuthenticationException(), $password));
        $this->listener->onLoginFailure($this->failure(new BadCredentialsException(), $code));

        self::assertSame(0, $this->failures($account));
    }

    private function locked(Account $account): Account
    {
        $accounts = $this->services->accounts();

        for ($failure = 0; $failure < 5; ++$failure) {
            $accounts->recordFailedSignIn($account);
        }

        $stored = $this->services->accounts->get($account->id());
        self::assertInstanceOf(Account::class, $stored);
        self::assertTrue($stored->isLocked($this->services->clock->now()));

        return $stored;
    }

    /**
     * @phpstan-impure
     */
    private function failures(Account $account): ?int
    {
        return $this->services->accounts->get($account->id())?->failedSignIns();
    }

    private function refusal(PasswordCredentials $credentials): LockedAccountException
    {
        try {
            $this->listener->onCheckPassport($this->event($credentials));
        } catch (LockedAccountException $lockedAccountException) {
            return $lockedAccountException;
        }

        self::fail('A locked account is refused.');
    }

    private function event(PasswordCredentials $credentials): CheckPassportEvent
    {
        $provider = new AccountUserProvider($this->services->accounts);

        return new CheckPassportEvent(self::createStub(AuthenticatorInterface::class), new Passport(new UserBadge('ada@example.com', $provider->loadUserByIdentifier(...)), $credentials));
    }

    private function failure(AuthenticationException $exception, Passport $passport): LoginFailureEvent
    {
        return new LoginFailureEvent($exception, self::createStub(AuthenticatorInterface::class), new Request(), null, 'main', $passport);
    }
}
