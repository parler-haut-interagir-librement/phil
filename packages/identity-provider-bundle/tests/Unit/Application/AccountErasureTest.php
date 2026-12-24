<?php

declare(strict_types=1);

namespace Phil\IdentityProviderBundle\Tests\Unit\Application;

use Override;
use Phil\IdentityProviderBundle\Application\AccountErasure;
use Phil\IdentityProviderBundle\Application\Event\IdentityEventType;
use Phil\IdentityProviderBundle\Application\Sessions;
use Phil\IdentityProviderBundle\Application\SignedLinks;
use Phil\IdentityProviderBundle\Application\SignInMethods;
use Phil\IdentityProviderBundle\Domain\Account\AccountState;
use Phil\IdentityProviderBundle\Domain\Account\AddressPurpose;
use Phil\IdentityProviderBundle\Domain\Model\Account\Account;
use Phil\IdentityProviderBundle\Domain\Model\Account\AccountAddress;
use Phil\IdentityProviderBundle\Domain\Model\External\LinkedIdentity;
use Phil\IdentityProviderBundle\Domain\Model\Link\LinkToken;
use Phil\IdentityProviderBundle\Domain\Model\Oidc\AuthorizationCode;
use Phil\IdentityProviderBundle\Domain\Model\Oidc\Consent;
use Phil\IdentityProviderBundle\Domain\Model\Oidc\IssuedToken;
use Phil\IdentityProviderBundle\Domain\Model\Passkey\Passkey;
use Phil\IdentityProviderBundle\Domain\Model\Session\AccountSession;
use Phil\IdentityProviderBundle\Domain\Model\Totp\RecoveryCodeSet;
use Phil\IdentityProviderBundle\Domain\Model\Totp\TotpCredential;
use Phil\IdentityProviderBundle\Domain\Oidc\TokenKind;
use Phil\IdentityProviderBundle\Domain\WebAuthn\RegisteredCredential;
use Phil\IdentityProviderBundle\Infrastructure\Memory\InMemoryAccountAddressRepository;
use Phil\IdentityProviderBundle\Infrastructure\Memory\InMemoryAccountSessionRepository;
use Phil\IdentityProviderBundle\Infrastructure\Memory\InMemoryClientRepository;
use Phil\IdentityProviderBundle\Infrastructure\Memory\InMemoryGrantRepository;
use Phil\IdentityProviderBundle\Infrastructure\Memory\InMemoryLinkedIdentityRepository;
use Phil\IdentityProviderBundle\Infrastructure\Memory\InMemoryLinkTokenRepository;
use Phil\IdentityProviderBundle\Infrastructure\Memory\InMemoryPasskeyRepository;
use Phil\IdentityProviderBundle\Infrastructure\Memory\InMemorySecondFactorRepository;
use Phil\IdentityProviderBundle\Tests\Unit\Fixture\RecordingLogout;
use Phil\IdentityProviderBundle\Tests\Unit\Fixture\Services;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(AccountErasure::class)]
#[CoversClass(SignInMethods::class)]
final class AccountErasureTest extends TestCase
{
    private Services $services;

    private InMemoryAccountAddressRepository $addresses;

    private InMemoryAccountSessionRepository $sessions;

    private InMemoryGrantRepository $grants;

    private InMemoryClientRepository $clients;

    private InMemoryPasskeyRepository $passkeys;

    private InMemorySecondFactorRepository $factors;

    private InMemoryLinkedIdentityRepository $identities;

    private InMemoryLinkTokenRepository $linkTokens;

    private RecordingLogout $notifier;

    #[Override]
    protected function setUp(): void
    {
        $this->services = new Services();
        $this->addresses = new InMemoryAccountAddressRepository();
        $this->sessions = new InMemoryAccountSessionRepository();
        $this->grants = new InMemoryGrantRepository();
        $this->clients = new InMemoryClientRepository();
        $this->passkeys = new InMemoryPasskeyRepository();
        $this->factors = new InMemorySecondFactorRepository();
        $this->identities = new InMemoryLinkedIdentityRepository();
        $this->linkTokens = new InMemoryLinkTokenRepository();
        $this->notifier = new RecordingLogout();
    }

    public function testTheExportGivesWhatTheProviderHoldsAndNoSecret(): void
    {
        $erasure = $this->erasure();
        [$ada] = $this->populate();
        $now = $this->services->clock->now()->format(\DATE_ATOM);
        $export = $erasure->export($ada->id());

        self::assertSame(['account', 'addresses', 'sessions', 'passkeys', 'second_factors', 'linked_identities', 'consents', 'tokens'], array_keys($export));
        self::assertSame([
            'id' => $ada->id(),
            'email' => 'ada@example.com',
            'email_verified_at' => null,
            'pending_email' => 'ada@lovelace.example',
            'display_name' => 'Ada',
            'phone' => '+15145550123',
            'phone_verified_at' => $now,
            'has_password' => true,
            'password_changed_at' => $now,
            'roles' => ['ROLE_USER', 'ROLE_ADMIN'],
            'state' => 'active',
            'state_changed_at' => null,
            'created_at' => $now,
        ], $export['account']);
        self::assertSame([['purpose' => 'recovery', 'address' => 'ada@backup.example', 'verified_at' => null, 'created_at' => $now]], $export['addresses']);
        self::assertSame([['device' => 'Firefox on Linux', 'methods' => ['pwd'], 'risky' => false, 'created_at' => $now, 'last_seen_at' => $now, 'closed_at' => null]], $export['sessions']);
        self::assertSame([['name' => 'Phone', 'authenticator' => '01010101-0101-0101-0101-010101010101', 'backed_up' => true, 'created_at' => $now, 'last_used_at' => null]], $export['passkeys']);
        self::assertSame(['totp' => ['created_at' => $now, 'confirmed_at' => null], 'recovery_codes' => ['created_at' => $now, 'remaining' => 2]], $export['second_factors']);
        self::assertSame([['provider' => 'google', 'subject' => '1234', 'linked_at' => $now, 'last_used_at' => null]], $export['linked_identities']);
        self::assertSame([['client' => 'app', 'scopes' => ['openid', 'email'], 'granted_at' => $now]], $export['consents']);
        $clock = $this->services->clock->now();
        self::assertSame([
            ['client' => 'app', 'kind' => 'access', 'scopes' => ['openid'], 'issued_at' => $now, 'expires_at' => $clock->modify('+10 minutes')->format(\DATE_ATOM)],
            ['client' => 'app', 'kind' => 'refresh', 'scopes' => ['openid', 'offline_access'], 'issued_at' => $clock->modify('+1 second')->format(\DATE_ATOM), 'expires_at' => $clock->modify('+30 days')->format(\DATE_ATOM)],
            ['client' => 'app', 'kind' => 'access', 'scopes' => ['openid'], 'issued_at' => $clock->modify('+2 seconds')->format(\DATE_ATOM), 'expires_at' => $clock->modify('+10 minutes')->format(\DATE_ATOM)],
        ], $export['tokens']);
        self::assertStringNotContainsString('$argon2id', (string) json_encode($export), 'never the hash of the password');
        self::assertStringNotContainsString('secret', (string) json_encode($export));

        self::assertSame([], $erasure->export('unknown'));
        self::assertSame(['account'], array_keys($this->erasure()->export($this->services->account('carol@example.com')->id())), 'an account with nothing else gives its row alone');
        self::assertSame(['account', 'addresses'], array_keys(new AccountErasure($this->services->accounts, $this->addresses, $this->services->journal, $this->services->clock)->export($ada->id())), 'the stores of the modules turned off are left out');
    }

    public function testTheErasureLeavesOnlyTheIdentifierOfTheAccount(): void
    {
        $erasure = $this->erasure();
        [$ada, $bob, $session] = $this->populate();
        $this->services->clock->modify('+1 minute');

        self::assertTrue($erasure->erase($ada->id()));
        $id = $ada->id();
        $stored = $this->services->accounts->get($id);
        self::assertNotNull($stored);
        self::assertTrue($stored->isErased());
        self::assertSame([AccountState::Closed, null, null, null], [$stored->state(), $stored->displayName(), $stored->passwordHash(), $stored->phone()]);
        self::assertNull($this->services->accounts->findByEmail('ada@example.com'));

        self::assertSame([], $this->sessions->forAccount($id));
        self::assertSame([[$session->id(), $id, ['app']]], $this->notifier->ended, 'the clients of the session are told');
        self::assertNull($this->grants->token('jti-1'));
        self::assertNull($this->grants->token('jti-2'));
        self::assertNull($this->grants->code(AuthorizationCode::idOf('code')));
        self::assertNull($this->grants->token('jti-3'));
        self::assertTrue($this->grants->isFamilyRevoked('FAMILY-OFFLINE'), 'a refresh under way finds its family revoked');
        self::assertFalse($this->grants->isFamilyRevoked('FAMILY-SESSION'), 'closing the session revoked its tokens already');
        self::assertSame([], $this->clients->consentsOf($id));
        self::assertSame([], $this->passkeys->forAccount($id));
        self::assertNull($this->factors->totp($id));
        self::assertNull($this->factors->recoveryCodes($id));
        self::assertSame([], $this->identities->forAccount($id));
        self::assertSame([], $this->addresses->forAccount($id));
        self::assertSame(0, $this->linkTokens->revoke($id));
        self::assertSame([IdentityEventType::AccountErased->value, $id, []], $this->services->audit->last());

        // The other account keeps everything.
        self::assertFalse($this->services->accounts->get($bob->id())?->isErased());
        self::assertNotNull($this->grants->token('jti-bob'));
        self::assertCount(1, $this->passkeys->forAccount($bob->id()));

        $this->grants->purge($this->services->clock->now()->modify('+1 day'));
        self::assertTrue($this->grants->isFamilyRevoked('FAMILY-OFFLINE'), 'the mark lasts as long as the last token of the account');
        $this->grants->purge($this->services->clock->now()->modify('+31 days'));
        self::assertFalse($this->grants->isFamilyRevoked('FAMILY-OFFLINE'));

        // Running it again finds nothing more and writes nothing.
        $events = \count($this->services->audit->actions());
        self::assertTrue($erasure->erase($id));
        self::assertCount($events, $this->services->audit->actions());
        self::assertFalse($erasure->erase('unknown'));
    }

    public function testTheSignInMethodsAreRemovedAndCounted(): void
    {
        [$ada, $bob] = $this->populate();
        $methods = new SignInMethods($this->addresses, $this->passkeys, $this->factors, $this->identities, $this->clients);

        self::assertSame(['passkeys' => 1, 'totp' => 1, 'recovery_codes' => 1, 'identities' => 1, 'addresses' => 1, 'consents' => 1], $methods->removeAll($ada->id()));
        self::assertSame([], $methods->removeAll($ada->id()));
        self::assertNull($this->factors->totp($ada->id()));
        self::assertNull($this->factors->recoveryCodes($ada->id()));
        self::assertCount(1, $this->passkeys->forAccount($bob->id()));
        self::assertSame([], new SignInMethods($this->addresses)->removeAll($bob->id()));
    }

    public function testTheTablesErasedAreThoseOfTheStoresTurnedOn(): void
    {
        self::assertSame([
            AccountAddress::TABLE,
            AccountSession::TABLE,
            AuthorizationCode::TABLE,
            IssuedToken::TABLE,
            Consent::TABLE,
            Passkey::TABLE,
            TotpCredential::TABLE,
            RecoveryCodeSet::TABLE,
            LinkedIdentity::TABLE,
            LinkToken::TABLE,
        ], $this->erasure()->deletedTables());

        $signed = new AccountErasure($this->services->accounts, $this->addresses, $this->services->journal, $this->services->clock, links: new SignedLinks('a secret of the application, long enough', $this->services->clock));
        self::assertSame([AccountAddress::TABLE], $signed->deletedTables());
        $alone = new AccountErasure($this->services->accounts, $this->addresses, $this->services->journal, $this->services->clock);
        self::assertSame([AccountAddress::TABLE], $alone->deletedTables());

        $ada = $this->services->account();
        self::assertTrue($alone->erase($ada->id()));
        self::assertTrue($this->services->accounts->get($ada->id())?->isErased());
    }

    private function erasure(): AccountErasure
    {
        $sessions = new Sessions($this->sessions, $this->services->journal, $this->services->clock, grants: $this->grants, logout: $this->notifier);

        return new AccountErasure(
            $this->services->accounts,
            $this->addresses,
            $this->services->journal,
            $this->services->clock,
            $sessions,
            $this->sessions,
            $this->grants,
            $this->clients,
            $this->passkeys,
            $this->factors,
            $this->identities,
            new SignedLinks('a secret of the application, long enough', $this->services->clock, tokens: $this->linkTokens),
        );
    }

    /**
     * Ada with something in each store, and Bob with a token and a passkey.
     *
     * @return array{Account, Account, AccountSession}
     */
    private function populate(): array
    {
        $now = $this->services->clock->now();
        $ada = $this->services->account();
        $ada->verifyPhone('+15145550123', $now);
        $ada->grantRoles(['ROLE_ADMIN']);
        $ada->requestEmailChange('ada@lovelace.example');

        $this->services->accounts->save($ada);
        $bob = $this->services->account('bob@example.com');
        $id = $ada->id();

        $this->addresses->save(AccountAddress::add($id, AddressPurpose::Recovery, 'ada@backup.example', 'ada@backup.example', $now));
        $session = AccountSession::open(str_repeat('s', 43), $id, 'Firefox on Linux', ['pwd'], false, $now);
        $this->sessions->save($session);
        $this->grants->saveCode(AuthorizationCode::issue('code', 'app', $id, 'https://a/cb', ['openid'], null, null, $now, [], null, 'FAMILY-CODE', $now->modify('+60 seconds')));
        $this->grants->saveToken(
            IssuedToken::issue('jti-1', TokenKind::Access, 'FAMILY-SESSION', 'app', $id, ['openid'], $session->id(), $now, ['pwd'], $now, $now->modify('+10 minutes')),
            IssuedToken::issue('jti-2', TokenKind::Refresh, 'FAMILY-OFFLINE', 'app', $id, ['openid', 'offline_access'], null, $now, [], $now->modify('+1 second'), $now->modify('+30 days')),
            IssuedToken::issue('jti-3', TokenKind::Access, 'FAMILY-OFFLINE', 'app', $id, ['openid'], null, $now, [], $now->modify('+2 seconds'), $now->modify('+10 minutes')),
            IssuedToken::issue('jti-bob', TokenKind::Access, 'FAMILY-BOB', 'app', $bob->id(), [], null, $now, [], $now, $now->modify('+10 minutes')),
        );
        $this->clients->saveConsent(Consent::grant($id, 'app', ['openid', 'email'], $now));
        $this->passkeys->save(
            Passkey::register($id, new RegisteredCredential('ada', 'cose', 0, str_repeat("\x01", 16), true, true, true), 'Phone', $now),
            Passkey::register($bob->id(), new RegisteredCredential('bob', 'cose', 0, str_repeat("\x02", 16), true, false, false), 'Key', $now),
        );
        $this->factors->save(TotpCredential::enroll($id, 'secret', $now), RecoveryCodeSet::generate($id, ['h1', 'h2'], $now));
        $this->identities->save(LinkedIdentity::link($id, 'google', '1234', $now));
        new SignedLinks('a secret of the application, long enough', $this->services->clock, tokens: $this->linkTokens)->sign(SignedLinks::RESET, $ada);

        return [$ada, $bob, $session];
    }
}
