<?php

declare(strict_types=1);

namespace Phil\IdentityProviderBundle\Tests\Unit\Application;

use LogicException;
use Phil\IdentityProviderBundle\Application\Accounts;
use Phil\IdentityProviderBundle\Application\AccountUser;
use Phil\IdentityProviderBundle\Application\Event\IdentityEvent;
use Phil\IdentityProviderBundle\Application\Event\IdentityEventType;
use Phil\IdentityProviderBundle\Application\Exception\Refused;
use Phil\IdentityProviderBundle\Application\Journal;
use Phil\IdentityProviderBundle\Application\Oidc\GrantRevocation;
use Phil\IdentityProviderBundle\Application\Oidc\ProviderSettings;
use Phil\IdentityProviderBundle\Application\PasswordRules;
use Phil\IdentityProviderBundle\Application\Sessions;
use Phil\IdentityProviderBundle\Application\SignInMethods;
use Phil\IdentityProviderBundle\Domain\Account\AccountState;
use Phil\IdentityProviderBundle\Domain\Jose\SigningAlgorithm;
use Phil\IdentityProviderBundle\Domain\Model\Account\Account;
use Phil\IdentityProviderBundle\Domain\Model\Oidc\Consent;
use Phil\IdentityProviderBundle\Domain\Model\Oidc\IssuedToken;
use Phil\IdentityProviderBundle\Domain\Model\Passkey\Passkey;
use Phil\IdentityProviderBundle\Domain\Model\Totp\RecoveryCodeSet;
use Phil\IdentityProviderBundle\Domain\Model\Totp\TotpCredential;
use Phil\IdentityProviderBundle\Domain\Oidc\TokenKind;
use Phil\IdentityProviderBundle\Domain\Security\LockoutPolicy;
use Phil\IdentityProviderBundle\Domain\WebAuthn\RegisteredCredential;
use Phil\IdentityProviderBundle\Infrastructure\Http\TerminateAfterResponse;
use Phil\IdentityProviderBundle\Infrastructure\Memory\InMemoryAccountAddressRepository;
use Phil\IdentityProviderBundle\Infrastructure\Memory\InMemoryAccountSessionRepository;
use Phil\IdentityProviderBundle\Infrastructure\Memory\InMemoryClientRepository;
use Phil\IdentityProviderBundle\Infrastructure\Memory\InMemoryGrantRepository;
use Phil\IdentityProviderBundle\Infrastructure\Memory\InMemoryLinkedIdentityRepository;
use Phil\IdentityProviderBundle\Infrastructure\Memory\InMemoryPasskeyRepository;
use Phil\IdentityProviderBundle\Infrastructure\Memory\InMemorySecondFactorRepository;
use Phil\IdentityProviderBundle\Tests\Unit\Fixture\CountingAccounts;
use Phil\IdentityProviderBundle\Tests\Unit\Fixture\CountingHasher;
use Phil\IdentityProviderBundle\Tests\Unit\Fixture\Services;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasher;
use Symfony\Component\Security\Core\User\InMemoryUser;

#[CoversClass(Accounts::class)]
#[CoversClass(PasswordRules::class)]
#[CoversClass(Journal::class)]
#[CoversClass(IdentityEvent::class)]
#[CoversClass(Refused::class)]
#[CoversClass(AccountUser::class)]
final class AccountsTest extends TestCase
{
    public function testRegistration(): void
    {
        $services = new Services();
        $events = [];
        $services->events->addListener(IdentityEvent::class, static function (IdentityEvent $event) use (&$events): void {
            $events[] = $event;
        });
        $account = $services->accounts()->register(' Ada@Example.com ', Services::STRONG, 'Ada');

        self::assertNotNull($account);
        self::assertSame(26, \strlen($account->id()));
        self::assertSame('ada@example.com', $account->email());
        self::assertSame('Ada', $account->displayName());
        self::assertSame(Services::STRONG, $account->passwordHash());
        self::assertSame($services->clock->now()->getTimestamp(), $account->passwordChangedAt()?->getTimestamp());
        self::assertEquals($account, $services->accounts->get($account->id()));
        self::assertSame([IdentityEventType::AccountRegistered->value], $services->audit->actions());
        self::assertCount(1, $events);
        self::assertSame(IdentityEventType::AccountRegistered, $events[0]->type);
        self::assertSame($account->id(), $events[0]->accountId);
        self::assertSame([], $events[0]->context);
    }

    public function testAKnownAddressCreatesNothingAndSaysNothingDifferent(): void
    {
        $services = new Services();
        $account = $services->account();

        self::assertNull($services->accounts()->register('ADA@example.com', Services::STRONG));
        self::assertSame([IdentityEventType::AccountRegistered->value, IdentityEventType::RegistrationForKnownEmail->value], $services->audit->actions());
        self::assertSame($account->id(), $services->audit->records[1][1]);
    }

    public function testWithAfterResponseTheEventsOfRegistrationWaitUntilTheResponseIsOut(): void
    {
        $services = new Services();
        $afterResponse = new TerminateAfterResponse();
        $accounts = new Accounts($services->accounts, $services->hasher, $services->rules, $services->journal, $services->clock, afterResponse: $afterResponse);

        $account = $accounts->register('ada@example.com', Services::STRONG);
        self::assertNull($accounts->register('ADA@example.com', Services::STRONG));
        self::assertNotNull($account);
        self::assertEquals($account, $services->accounts->get($account->id()), 'the account is saved at once');
        self::assertSame([], $services->audit->actions());

        $afterResponse->run();
        self::assertSame([IdentityEventType::AccountRegistered->value, IdentityEventType::RegistrationForKnownEmail->value], $services->audit->actions());
        self::assertSame([$account->id(), $account->id()], array_column($services->audit->records, 1));
    }

    public function testAKnownAddressHashesThePasswordAsANewAccountWould(): void
    {
        $services = new Services();
        $services->account();

        $hasher = new CountingHasher();
        $accounts = new Accounts($services->accounts, new UserPasswordHasher($hasher->factory(AccountUser::class)), $services->rules, $services->journal, $services->clock);

        self::assertNull($accounts->register('ada@example.com', Services::STRONG));
        self::assertSame([Services::STRONG], $hasher->hashed);
        self::assertSame(Services::STRONG, $services->accounts->findByEmail('ada@example.com')?->passwordHash());

        self::assertNull($accounts->register('ada@example.com', null));
        self::assertSame([Services::STRONG], $hasher->hashed);
    }

    public function testTheExactAddressIsLookedUpBeforeTheCanonicalOne(): void
    {
        $services = new Services();
        $services->account();
        $services->account('bob@example.com');

        $counting = new CountingAccounts($services->accounts);
        $accounts = new Accounts($counting, $services->hasher, $services->rules, $services->journal, $services->clock);

        self::assertNull($accounts->register('ada@example.com', Services::STRONG));
        self::assertSame(0, $counting->canonicalLookups);

        $ada = $services->accounts->findByEmail('ada@example.com') ?? throw new LogicException();

        try {
            $accounts->changeEmail($ada, 'bob@example.com');
            self::fail('taken');
        } catch (Refused $refused) {
            self::assertSame(['email.taken'], $refused->reasons);
        }

        self::assertSame(0, $counting->canonicalLookups);
    }

    public function testLeavingActiveWithoutSessionsStoreStillChangesTheState(): void
    {
        $services = new Services();
        $account = $services->account();

        self::assertTrue($services->accounts()->changeState($account, AccountState::Suspended));
        self::assertSame(AccountState::Suspended, $account->state());
    }

    public function testAnAccountWithoutPassword(): void
    {
        $services = new Services();
        $account = $services->accounts()->register('ada@example.com', null);

        self::assertNotNull($account);
        self::assertFalse($account->hasPassword());
        self::assertNull($account->passwordChangedAt());
    }

    public function testRegistrationRefusals(): void
    {
        $services = new Services();

        foreach ([
            ['not an address', Services::STRONG, null, 'email.invalid'],
            ['ada@example.com', 'short', null, 'password.too_short'],
            ['ada@example.com', 'password', null, 'password.too_weak'],
            ['ada@example.com', Services::STRONG, str_repeat('n', 101), 'name.too_long'],
            ['ada@example.com', Services::STRONG, "Ada\nhttps://phishing.example", 'name.invalid'],
            ['ada@example.com', Services::STRONG, "Ada\u{2028}Lovelace", 'name.invalid'],
            ['ada@example.com', Services::STRONG, "Ada\u{2029}Lovelace", 'name.invalid'],
            ['ada@example.com', Services::STRONG, "Ada\xFF", 'name.invalid'],
        ] as [$email, $password, $name, $reason]) {
            try {
                $services->accounts()->register($email, $password, $name);
                self::fail($reason);
            } catch (Refused $refused) {
                self::assertSame([$reason], $refused->reasons);
                self::assertSame($reason, $refused->getMessage());
            }
        }

        self::assertSame([], $services->audit->actions());
    }

    public function testThePasswordRules(): void
    {
        $services = new Services(breaches: true);
        $account = $services->account();

        self::assertSame([], $services->rules->problems(Services::STRONG));
        self::assertSame(['password.too_short'], $services->rules->problems('1234567'));
        self::assertSame(['password.too_long'], $services->rules->problems(str_repeat('a', 4097)));
        self::assertSame(['password.too_weak'], $services->rules->problems('ada@example.com', $account));
        self::assertSame(['password.too_weak'], $services->rules->problems('qwertyuiop'));
        self::assertSame(['password.too_weak'], $services->rules->problems('xenoblaster1984', email: 'xenoblaster1984@example.com'));
        self::assertSame(['password.breached'], $services->rules->problems('zebra crossing violin quartz'));
        self::assertSame([], new Services()->rules->problems('zebra crossing violin quartz'));
        self::assertSame([], $services->rules->problems(str_repeat('é', 8).' violin quartz'));
    }

    public function testTheAddressAndItsVerification(): void
    {
        $services = new Services();
        $accounts = $services->accounts();
        $account = $services->account();
        $services->account('bob@example.com');

        $accounts->verifyEmail($account);
        $accounts->verifyEmail($account);
        self::assertTrue($services->accounts->get($account->id())?->isEmailVerified());
        self::assertCount(1, array_keys($services->audit->actions(), IdentityEventType::EmailVerified->value, true));

        self::assertFalse($accounts->changeEmail($account, 'ADA@example.com'));
        self::assertTrue($account->isEmailVerified());
        self::assertNull($accounts->confirmEmailChange($account));
        self::assertTrue($accounts->changeEmail($account, 'ada2@example.com'));
        // The address waits: the account signs in, verified, at the former one until the link is followed.
        self::assertTrue($account->isEmailVerified());
        self::assertSame(['ada@example.com', 'ada2@example.com'], [$account->email(), $account->pendingEmail()]);
        self::assertSame('ada2@example.com', $services->accounts->get($account->id())->pendingEmail());
        self::assertNull($accounts->findByEmail('ada2@example.com'));
        self::assertSame([IdentityEventType::EmailChangeRequested->value, $account->id(), []], $services->audit->last());
        self::assertNotContains(IdentityEventType::EmailChanged->value, $services->audit->actions());

        // Asking for the current address again drops the change; asking again for the new one brings it back.
        self::assertFalse($accounts->changeEmail($account, 'ada@example.com'));
        self::assertNull($account->pendingEmail());
        self::assertNull($services->accounts->get($account->id())->pendingEmail());
        self::assertTrue($accounts->changeEmail($account, 'ada2@example.com'));

        $services->clock->modify('+1 minute');
        self::assertSame('ada@example.com', $accounts->confirmEmailChange($account));
        self::assertSame(['ada2@example.com', 'ada2@example.com', null], [$account->email(), $account->emailCanonical(), $account->pendingEmail()]);
        self::assertEquals($services->clock->now(), $account->emailVerifiedAt());
        self::assertEquals($account, $accounts->findByEmail('ada2@example.com'));
        self::assertEquals($account, $accounts->get($account->id()));
        self::assertSame([IdentityEventType::EmailChanged->value, $account->id(), []], $services->audit->last());
        self::assertNull($accounts->confirmEmailChange($account));

        // An address another account took meanwhile is refused, and the change still waits.
        self::assertTrue($accounts->changeEmail($account, 'carol@example.com'));
        $services->account('carol@example.com');

        try {
            $accounts->confirmEmailChange($account);
            self::fail('Confirmed.');
        } catch (Refused $refused) {
            self::assertSame(['email.taken'], $refused->reasons);
        }

        self::assertSame(['ada2@example.com', 'carol@example.com'], [$services->accounts->get($account->id())?->email(), $account->pendingEmail()]);
        self::assertFalse($accounts->changeEmail($account, 'ada2@example.com'));

        foreach (['bob@example.com' => 'email.taken', 'nope' => 'email.invalid'] as $email => $reason) {
            try {
                $accounts->changeEmail($account, $email);
                self::fail($reason);
            } catch (Refused $refused) {
                self::assertSame([$reason], $refused->reasons);
            }
        }

        $accounts->rename($account, 'Ada L.');
        self::assertSame('Ada L.', $account->displayName());

        $this->expectException(Refused::class);
        $accounts->rename($account, str_repeat('n', 101));
    }

    public function testANewNameIsToldWithoutTheNameAndTheSameOneIsNot(): void
    {
        $services = new Services();
        $account = $services->account();
        $renamed = [IdentityEventType::AccountRenamed->value, $account->id(), []];
        $services->accounts()->rename($account, 'Ada L.');
        self::assertSame($renamed, $services->audit->last());

        $services->accounts()->rename($account, ' Ada L. ');
        $services->accounts()->rename($account, null);
        $services->accounts()->rename($account, '');

        try {
            $services->accounts()->rename($account, str_repeat('n', 101));
            self::fail('A name too long was kept.');
        } catch (Refused) {
            self::assertCount(2, array_keys($services->audit->actions(), IdentityEventType::AccountRenamed->value, true));
        }
    }

    public function testThePassword(): void
    {
        $services = new Services();
        $accounts = $services->accounts();
        $account = $services->account();

        try {
            $accounts->changePassword($account, 'violet staple horse battery correct', 'wrong');
            self::fail('Changed with a wrong password.');
        } catch (Refused $refused) {
            self::assertSame(['password.current_invalid'], $refused->reasons);
        }

        try {
            $accounts->changePassword($account, 'short', Services::STRONG);
            self::fail('Changed to a short password.');
        } catch (Refused $refused) {
            self::assertSame(['password.too_short'], $refused->reasons);
        }

        $services->clock->modify('+1 hour');
        $accounts->changePassword($account, 'violet staple horse battery correct', Services::STRONG);
        self::assertSame('violet staple horse battery correct', $account->passwordHash());
        self::assertSame($services->clock->now()->getTimestamp(), $account->passwordChangedAt()?->getTimestamp());
        $accounts->changePassword($account, Services::STRONG);
        self::assertSame(Services::STRONG, $account->passwordHash());

        $accounts->removePassword($account);
        self::assertFalse($account->hasPassword());
        self::assertSame([IdentityEventType::PasswordChanged->value, $account->id(), ['removed' => true]], array_last($services->audit->records));
        $accounts->changePassword($account, Services::STRONG, 'anything');
        self::assertTrue($account->hasPassword());
    }

    public function testFailuresLockTheAccountOnce(): void
    {
        $services = new Services();
        $accounts = $services->accounts(new LockoutPolicy(2, 60, 60));
        $account = $services->account();

        $accounts->recordFailedSignIn($account);
        self::assertFalse($services->accounts->get($account->id())?->isLocked($services->clock->now()));
        $accounts->recordFailedSignIn($account);
        self::assertTrue($services->accounts->get($account->id())?->isLocked($services->clock->now()));
        $accounts->recordFailedSignIn($account);
        $account = $services->accounts->get($account->id());
        self::assertNotNull($account);

        $locks = array_values(array_filter($services->audit->records, static fn (array $record): bool => IdentityEventType::AccountLocked->value === $record[0]));
        self::assertCount(1, $locks);
        self::assertSame(['until' => $services->clock->now()->getTimestamp() + 60], $locks[0][2]);
        self::assertSame(['failures' => 3], $services->audit->last()[2]);

        $accounts->recordSignIn($account);
        self::assertSame(0, $account->failedSignIns());
        self::assertFalse($account->isLocked($services->clock->now()));

        $saved = clone $account;
        $accounts->recordSignIn($account);
        self::assertEquals($saved, $account);
        $accounts->save($account);
    }

    public function testTwoFailedSignInsAtOnceCountTwice(): void
    {
        $services = new Services();
        $accounts = $services->accounts(new LockoutPolicy(2, 60, 60));
        $id = $services->account()->id();
        $first = $services->accounts->get($id);
        $second = $services->accounts->get($id);
        self::assertNotNull($first);
        self::assertNotNull($second);

        $accounts->recordFailedSignIn($first);
        $accounts->recordFailedSignIn($second);

        self::assertSame(2, $services->accounts->get($id)?->failedSignIns());
        self::assertTrue($services->accounts->get($id)->isLocked($services->clock->now()));
        self::assertSame([IdentityEventType::SignInFailed->value, $id, ['failures' => 2]], array_values(array_filter($services->audit->records, static fn (array $record): bool => IdentityEventType::SignInFailed->value === $record[0]))[1]);
    }

    public function testAFailedSignInOfAnAccountNoLongerStoredIsNotCounted(): void
    {
        $services = new Services();
        $account = $services->account();
        $services->accounts->remove($account);
        $before = \count($services->audit->records);

        $services->accounts()->recordFailedSignIn($account);

        self::assertCount($before, $services->audit->records);
    }

    public function testANewPasswordClosesTheOtherSessions(): void
    {
        $services = new Services();
        $store = new InMemoryAccountSessionRepository();
        $sessions = new Sessions($store, $services->journal, $services->clock);
        $accounts = $services->accounts(sessions: $sessions);
        $account = $services->account();
        $current = $sessions->open($account, 'Firefox on Linux', ['pwd']);
        $other = $sessions->open($account, 'Safari on iOS', ['pwd']);

        $accounts->changePassword($account, 'violet staple horse battery correct', keepSession: $current->id());

        self::assertFalse($store->get($current->id())?->isClosed());
        self::assertTrue($store->get($other->id())?->isClosed());

        $accounts->changePassword($account, Services::STRONG);
        self::assertTrue($store->get($current->id())->isClosed());
    }

    public function testANewPasswordDropsTheChangeOfAddressThatWaits(): void
    {
        $services = new Services();
        $accounts = $services->accounts();
        $account = $services->account();

        foreach ([
            static fn () => $accounts->changePassword($account, 'violet staple horse battery correct'),
            static fn () => $accounts->removePassword($account),
            static fn (): bool => $accounts->resetPassword($services->accounts->get($account->id()) ?? throw new LogicException(), Services::STRONG),
        ] as $newPassword) {
            self::assertTrue($accounts->changeEmail($account, 'intruder@example.com'));
            $newPassword();
            self::assertNull($services->accounts->get($account->id())?->pendingEmail());
            self::assertNull($accounts->confirmEmailChange($services->accounts->get($account->id()) ?? throw new LogicException()));
        }

        self::assertSame('ada@example.com', $services->accounts->get($account->id())?->email());
    }

    public function testANameKeepsItsLengthAndItsReason(): void
    {
        $services = new Services();
        $account = $services->account();
        $services->accounts()->rename($account, ' '.str_repeat('é', 100).' ');
        self::assertSame(str_repeat('é', 100), $account->displayName());

        foreach (["Ada\tLovelace" => 'name.invalid', str_repeat('é', 99)."\n." => 'name.too_long', str_repeat('é', 98)."\n. " => 'name.invalid'] as $name => $reason) {
            try {
                $services->accounts()->rename($account, $name);
                self::fail($reason);
            } catch (Refused $refused) {
                self::assertSame([$reason], $refused->reasons);
            }
        }
    }

    public function testANameNoDictionaryTakesWholeStillLetsThePasswordBeReset(): void
    {
        $services = new Services();
        $account = $services->account();
        $services->accounts()->rename($account, str_repeat('İ', 33));

        self::assertTrue($services->accounts()->resetPassword($account, 'violet staple horse battery correct'));
    }

    public function testAResetRevokesTheTokensOfNoSession(): void
    {
        $services = new Services();
        $account = $services->account();
        $now = $services->clock->now();
        $grants = new InMemoryGrantRepository();
        $grants->saveToken(IssuedToken::issue('token', TokenKind::Access, 'FAMILY', 'app', $account->id(), ['openid'], null, $now, [], $now, $now->modify('+1 day')));

        $settings = new ProviderSettings('https://id.example', SigningAlgorithm::ES256);
        $accounts = new Accounts($services->accounts, $services->hasher, $services->rules, $services->journal, $services->clock, grants: new GrantRevocation($grants, $settings));

        self::assertTrue($accounts->resetPassword($account, 'violet staple horse battery correct'));
        self::assertSame([], $grants->activeFor($account->id()));
        self::assertTrue($grants->isFamilyRevoked('FAMILY'));
        self::assertSame(0, $grants->purge($now->modify('+'.$settings->refreshTokenLifetime.' seconds')) - 1, 'the mark lives as long as a refresh token could');
    }

    public function testWhatOpensAnAccountIsCounted(): void
    {
        $services = new Services();
        $id = $services->account()->id();
        $now = $services->clock->now();
        [$addresses, $passkeys, $factors, $identities, $clients] = [new InMemoryAccountAddressRepository(), new InMemoryPasskeyRepository(), new InMemorySecondFactorRepository(), new InMemoryLinkedIdentityRepository(), new InMemoryClientRepository()];
        $methods = new SignInMethods($addresses, $passkeys, $factors, $identities, $clients);
        self::assertSame([], $methods->countOf($id));
        self::assertSame([], new SignInMethods($addresses)->countOf($id));

        $totp = TotpCredential::enroll($id, 'sealed', $now);
        $factors->save($totp);
        self::assertSame([], $methods->countOf($id), 'an application not confirmed opens nothing');
        $totp->accept(1, $now);

        $factors->save($totp);
        $factors->save(RecoveryCodeSet::generate($id, ['a', 'b'], $now));

        $passkeys->save(Passkey::register($id, new RegisteredCredential('key', 'cose', 0, str_repeat("\x01", 16), true, true, true), 'Phone', $now));
        $clients->saveConsent(Consent::grant($id, 'app', ['openid'], $now));
        self::assertSame(['passkeys' => 1, 'totp' => 1, 'recovery_codes' => 2, 'consents' => 1], $methods->countOf($id));
    }

    public function testAResetThatProvesTheAddressRemovesWhatWasAddedBefore(): void
    {
        $services = new Services();
        $passkeys = new InMemoryPasskeyRepository();
        $methods = new SignInMethods(new InMemoryAccountAddressRepository(), $passkeys);
        $accounts = new Accounts($services->accounts, $services->hasher, $services->rules, $services->journal, $services->clock, methods: $methods);
        $id = $services->account()->id();
        $now = $services->clock->now();
        $stored = static fn (): Account => $services->accounts->get($id) ?? throw new LogicException();
        $addMethods = static function () use ($services, $passkeys, $stored, $id, $now): void {
            $account = $stored();
            $account->verifyPhone('+15145550123', $now);

            $services->accounts->save($account);
            $passkeys->save(Passkey::register($id, new RegisteredCredential('key', 'cose', 0, str_repeat("\x01", 16), true, true, true), 'Phone', $now));
        };

        $addMethods();
        self::assertTrue($accounts->resetPassword($stored(), 'violet staple horse battery correct'));
        self::assertSame([], $passkeys->forAccount($id));
        self::assertNull($stored()->phone());
        self::assertSame([IdentityEventType::UnprovenMethodsRemoved->value, $id, ['passkeys' => 1, 'phone' => 1]], $services->audit->last());

        // Once the address is proven, what the person adds is theirs.
        $addMethods();
        self::assertTrue($accounts->resetPassword($stored(), Services::STRONG));
        self::assertCount(1, $passkeys->forAccount($id));
        self::assertSame('+15145550123', $stored()->phone());
        self::assertCount(1, array_keys($services->audit->actions(), IdentityEventType::UnprovenMethodsRemoved->value, true));
    }

    public function testAResetLinkSetsItsPasswordOnce(): void
    {
        $services = new Services();
        $store = new InMemoryAccountSessionRepository();
        $sessions = new Sessions($store, $services->journal, $services->clock);
        $accounts = $services->accounts(sessions: $sessions);
        $id = $services->account()->id();
        $session = $sessions->open($services->accounts->get($id) ?? throw new LogicException(), 'Firefox on Linux', ['pwd']);
        $first = $services->accounts->get($id);
        $second = $services->accounts->get($id);
        self::assertNotNull($first);
        self::assertNotNull($second);
        $services->clock->modify('+1 minute');

        self::assertTrue($accounts->resetPassword($first, 'violet staple horse battery correct'));
        self::assertFalse($accounts->resetPassword($second, 'zebra crossing violin quartz lamp'));

        $stored = $services->accounts->get($id);
        self::assertNotNull($stored);
        self::assertSame('violet staple horse battery correct', $stored->passwordHash());
        self::assertSame($services->clock->now()->getTimestamp(), $stored->passwordChangedAt()?->getTimestamp());
        self::assertTrue($stored->isEmailVerified());
        self::assertTrue($store->get($session->id())?->isClosed());
        self::assertSame([IdentityEventType::PasswordChanged->value, IdentityEventType::EmailVerified->value, IdentityEventType::SessionClosed->value], \array_slice($services->audit->actions(), -3));
        self::assertSame([IdentityEventType::PasswordChanged->value, $id, ['reset' => true]], $services->audit->records[\count($services->audit->records) - 3]);

        $third = $services->accounts->get($id);
        self::assertNotNull($third);
        self::assertTrue($accounts->resetPassword($third, Services::STRONG));
        self::assertSame(IdentityEventType::PasswordChanged->value, array_last($services->audit->actions()));
    }

    public function testAResetLinkStopsOnceThePasswordWasSetAgainEvenToTheSameHash(): void
    {
        $services = new Services();
        $accounts = $services->accounts();
        $id = $services->account()->id();
        $link = $services->accounts->get($id);
        self::assertNotNull($link);
        $services->clock->modify('+1 minute');
        $stored = $services->accounts->get($id);
        self::assertNotNull($stored);
        $stored->changePassword($stored->passwordHash(), $services->clock->now());
        $services->accounts->save($stored);

        self::assertFalse($accounts->resetPassword($link, 'violet staple horse battery correct'));
        self::assertSame(Services::STRONG, $services->accounts->get($id)?->passwordHash());

        try {
            $accounts->resetPassword($stored, 'short');
            self::fail('Reset to a short password.');
        } catch (Refused $refused) {
            self::assertSame(['password.too_short'], $refused->reasons);
        }
    }

    public function testAResetLinkSignedBeforeAChangeOfAddressSetsNoPassword(): void
    {
        $services = new Services();
        $accounts = $services->accounts();
        $id = $services->account()->id();
        $link = $services->accounts->get($id);
        $stored = $services->accounts->get($id);
        self::assertNotNull($link);
        self::assertNotNull($stored);
        $stored->requestEmailChange('new@example.com');
        $stored->confirmEmailChange($services->clock->now());

        $services->accounts->save($stored);

        self::assertFalse($accounts->resetPassword($link, 'violet staple horse battery correct'));
        self::assertSame(Services::STRONG, $services->accounts->get($id)?->passwordHash());
    }

    public function testAResetLinkGivesAPasswordToAnAccountThatHadNone(): void
    {
        $services = new Services();
        $account = $services->account('ada@example.com', null);
        $account->verifyEmail($services->clock->now());

        $services->accounts->save($account);
        $link = $services->accounts->get($account->id());
        self::assertNotNull($link);
        self::assertNull($link->passwordChangedAt());

        self::assertTrue($services->accounts()->resetPassword($link, Services::STRONG));

        self::assertSame(Services::STRONG, $services->accounts->get($account->id())?->passwordHash());
        self::assertSame(IdentityEventType::PasswordChanged->value, array_last($services->audit->actions()), 'An address already verified is not verified again.');
    }

    public function testTheUserOfSymfonySecurity(): void
    {
        $services = new Services();
        $account = $services->account();
        $user = new AccountUser($account);

        self::assertSame($account->id(), $user->getUserIdentifier());
        self::assertSame(['ROLE_USER'], $user->getRoles());
        self::assertSame(Services::STRONG, $user->getPassword());
        self::assertSame('ada@example.com', $user->getEmail());
        self::assertNull($user->getEmailVerifiedAt());
        self::assertSame($account->passwordChangedAt(), $user->getPasswordChangedAt());
        self::assertTrue($user->isEqualTo(new AccountUser($account)));
        self::assertFalse($user->isEqualTo(new InMemoryUser($account->id(), null)));
        self::assertFalse($user->isEqualTo(new AccountUser($services->account('bob@example.com'))));

        $copy = clone $account;
        $copy->grantRoles(['ROLE_ADMIN']);
        self::assertFalse($user->isEqualTo(new AccountUser($copy)));
        $copy = clone $account;
        $copy->disable($services->clock->now());
        self::assertFalse($user->isEqualTo(new AccountUser($copy)));
        $copy = clone $account;
        $copy->changePassword('other', $services->clock->now());
        self::assertFalse($user->isEqualTo(new AccountUser($copy)), 'A session signed in before the password changed ends.');
        $copy = clone $account;
        $copy->changePassword(null, $services->clock->now());
        self::assertFalse($user->isEqualTo(new AccountUser($copy)), 'A session signed in before the password was removed ends.');
        self::assertFalse(new AccountUser($copy)->isEqualTo($user));
        $copy = clone $account;
        $copy->changePassword(Services::STRONG, $services->clock->now()->modify('+1 hour'));
        self::assertTrue($user->isEqualTo(new AccountUser($copy)));
    }

    public function testAJournalWithoutDispatcher(): void
    {
        $services = new Services();
        new Journal($services->audit)->record(IdentityEventType::SessionOpened, null, ['session' => 's']);

        self::assertSame([[IdentityEventType::SessionOpened->value, null, ['session' => 's']]], $services->audit->records);
    }
}
