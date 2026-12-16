<?php

declare(strict_types=1);

namespace Phil\IdentityProviderBundle\Tests\Unit\Infrastructure;

use Override;
use Phil\IdentityProviderBundle\Application\AccountUser;
use Phil\IdentityProviderBundle\Domain\Model\Account\Account;
use Phil\IdentityProviderBundle\Infrastructure\Security\AccountUserProvider;
use Phil\IdentityProviderBundle\Infrastructure\Security\Exception\DisabledAccountException;
use Phil\IdentityProviderBundle\Infrastructure\Security\PasswordSignInListener;
use Phil\IdentityProviderBundle\Tests\Unit\Fixture\CountingHasher;
use Phil\IdentityProviderBundle\Tests\Unit\Fixture\Services;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\PasswordHasher\PasswordHasherInterface;
use Symfony\Component\Security\Core\Exception\BadCredentialsException;
use Symfony\Component\Security\Core\Exception\UserNotFoundException;
use Symfony\Component\Security\Http\Authenticator\AuthenticatorInterface;
use Symfony\Component\Security\Http\Authenticator\Passport\Badge\UserBadge;
use Symfony\Component\Security\Http\Authenticator\Passport\Credentials\CustomCredentials;
use Symfony\Component\Security\Http\Authenticator\Passport\Credentials\PasswordCredentials;
use Symfony\Component\Security\Http\Authenticator\Passport\Passport;
use Symfony\Component\Security\Http\Event\CheckPassportEvent;
use Symfony\Component\Security\Http\EventListener\CheckCredentialsListener;

#[CoversClass(PasswordSignInListener::class)]
final class UnknownAccountSignInTest extends TestCase
{
    private Services $services;

    private CountingHasher $hasher;

    private PasswordSignInListener $listener;

    #[Override]
    protected function setUp(): void
    {
        $this->services = new Services();
        $this->services->account();

        $this->hasher = new CountingHasher();
        $this->listener = new PasswordSignInListener($this->services->accounts(), $this->services->clock, $this->hasher->factory(AccountUser::class));
    }

    public function testAnUnknownAddressHashesThePasswordWithTheHasherOfTheAccounts(): void
    {
        try {
            $this->listener->onUnknownAccount($this->event('bob@example.com', new PasswordCredentials('guess')));
            self::fail('The unknown address is still refused.');
        } catch (UserNotFoundException $userNotFoundException) {
            self::assertSame('bob@example.com', $userNotFoundException->getUserIdentifier());
        }

        self::assertSame(['guess'], $this->hasher->hashed);
    }

    public function testATooLongPasswordOfAnUnknownAddressIsStillRefusedAsUnknown(): void
    {
        $this->expectException(UserNotFoundException::class);

        try {
            $this->listener->onUnknownAccount($this->event('bob@example.com', new PasswordCredentials(str_repeat('a', PasswordHasherInterface::MAX_PASSWORD_LENGTH + 1))));
        } finally {
            self::assertSame([], $this->hasher->hashed);
        }
    }

    public function testAKnownAddressLeavesThePasswordToTheCheckOfCredentials(): void
    {
        $this->listener->onUnknownAccount($this->event('ada@example.com', new PasswordCredentials('guess')));

        self::assertSame([], $this->hasher->hashed);
    }

    public function testADisabledAccountChecksItsHashThenIsRefusedAsAWrongPassword(): void
    {
        $account = $this->services->accounts->findByEmail('ada@example.com');
        self::assertInstanceOf(Account::class, $account);
        $account->disable($this->services->clock->now());
        $this->services->accounts->save($account);

        foreach (['guess', Services::STRONG] as $password) {
            try {
                $this->listener->onUnknownAccount($this->event('ada@example.com', new PasswordCredentials($password)));
                self::fail('The disabled account is refused.');
            } catch (DisabledAccountException $disabledAccountException) {
                self::assertInstanceOf(BadCredentialsException::class, $disabledAccountException);
                self::assertSame('Invalid credentials.', $disabledAccountException->getMessageKey());
            }
        }

        self::assertSame([(string) $account->passwordHash(), (string) $account->passwordHash()], array_column($this->hasher->verified, 0));
        self::assertSame(['guess', Services::STRONG], array_column($this->hasher->verified, 1));
    }

    public function testCredentialsAlreadyCheckedAreLeftAlone(): void
    {
        $event = $this->event('ada@example.com', new PasswordCredentials(Services::STRONG));
        new CheckCredentialsListener($this->hasher->factory(AccountUser::class))->checkPassport($event);

        $this->listener->onUnknownAccount($event);

        self::assertTrue($event->getPassport()->getBadge(PasswordCredentials::class)?->isResolved());
        self::assertSame([], $this->hasher->hashed);
    }

    public function testNothingIsHashedWithoutAPasswordToHash(): void
    {
        $this->listener->onUnknownAccount($this->event('bob@example.com', new PasswordCredentials('')));
        $this->listener->onUnknownAccount($this->event('bob@example.com', new CustomCredentials(static fn (): bool => false, 'code')));

        self::assertSame([], $this->hasher->hashed);
    }

    private function event(string $email, PasswordCredentials|CustomCredentials $credentials): CheckPassportEvent
    {
        $provider = new AccountUserProvider($this->services->accounts);

        return new CheckPassportEvent(self::createStub(AuthenticatorInterface::class), new Passport(new UserBadge($email, $provider->loadUserByIdentifier(...)), $credentials));
    }
}
