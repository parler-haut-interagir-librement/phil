<?php

declare(strict_types=1);

namespace Phil\IdentityProviderBundle\Application;

use DateTimeImmutable;
use DateTimeInterface;
use Phil\IdentityProviderBundle\Application\Event\IdentityEventType;
use Phil\IdentityProviderBundle\Domain\Contract\AccountAddressRepository;
use Phil\IdentityProviderBundle\Domain\Contract\AccountRepository;
use Phil\IdentityProviderBundle\Domain\Contract\AccountSessionRepository;
use Phil\IdentityProviderBundle\Domain\Contract\ClientRepository;
use Phil\IdentityProviderBundle\Domain\Contract\GrantRepository;
use Phil\IdentityProviderBundle\Domain\Contract\LinkedIdentityRepository;
use Phil\IdentityProviderBundle\Domain\Contract\PasskeyRepository;
use Phil\IdentityProviderBundle\Domain\Contract\SecondFactorRepository;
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
use Psr\Clock\ClockInterface;

/**
 * What the provider holds of a person, given out and erased, for an access or erasure request: the account, its
 * addresses, its sessions, its passkeys, its second factors, its linked identities, its consents and the tokens still
 * active, each store of a module turned on.
 *
 * The export gives what each says of the person, never a secret: no password hash, no key, no TOTP secret, no
 * recovery code, no token. The erasure closes the sessions — the clients that hold tokens issued in them are told
 * through the back-channel logout —, revokes the families of the other tokens, then deletes the codes and tokens, the
 * consents, the passkeys, the second factors, the linked identities, the addresses, the links still out and the
 * sessions, and erases the account last (`Account::erase()`): closed, its address replaced by one nobody reads, its
 * name, password and phone removed. The row and the identifier stay, since the journal, the pairwise subjects given to
 * the clients and the other bundles name only them.
 *
 * Each step changes only what is still there: an erasure cut short is finished by running it again, and running it
 * again on an erased account finds nothing more.
 */
final readonly class AccountErasure
{
    public function __construct(
        private AccountRepository $accounts,
        private AccountAddressRepository $addresses,
        private Journal $journal,
        private ClockInterface $clock,
        private ?Sessions $sessions = null,
        private ?AccountSessionRepository $sessionStore = null,
        private ?GrantRepository $grants = null,
        private ?ClientRepository $clients = null,
        private ?PasskeyRepository $passkeys = null,
        private ?SecondFactorRepository $secondFactors = null,
        private ?LinkedIdentityRepository $identities = null,
        private ?SignedLinks $links = null,
    ) {
    }

    /**
     * What the provider holds of the account, by part; empty for an account it does not know.
     *
     * @return array<string, mixed>
     */
    public function export(string $accountId): array
    {
        $account = $this->accounts->get($accountId);

        if (!$account instanceof Account) {
            return [];
        }

        $id = $account->id();
        $totp = $this->secondFactors?->totp($id);
        $codes = $this->secondFactors?->recoveryCodes($id);

        return array_filter([
            'account' => [
                'id' => $id,
                'email' => $account->email(),
                'email_verified_at' => self::date($account->emailVerifiedAt()),
                'pending_email' => $account->pendingEmail(),
                'display_name' => $account->displayName(),
                'phone' => $account->phone(),
                'phone_verified_at' => self::date($account->phoneVerifiedAt()),
                'has_password' => $account->hasPassword(),
                'password_changed_at' => self::date($account->passwordChangedAt()),
                'roles' => $account->roles(),
                'state' => $account->state()->value,
                'state_changed_at' => self::date($account->stateChangedAt()),
                'created_at' => self::date($account->createdAt()),
            ],
            'addresses' => array_map(static fn (AccountAddress $address): array => [
                'purpose' => $address->purpose()->value,
                'address' => $address->address(),
                'verified_at' => self::date($address->verifiedAt()),
                'created_at' => self::date($address->createdAt()),
            ], $this->addresses->forAccount($id)),
            'sessions' => array_map(static fn (AccountSession $session): array => [
                'device' => $session->device(),
                'methods' => $session->methods(),
                'risky' => $session->isRisky(),
                'created_at' => self::date($session->createdAt()),
                'last_seen_at' => self::date($session->lastSeenAt()),
                'closed_at' => self::date($session->closedAt()),
            ], $this->sessionStore?->forAccount($id) ?? []),
            'passkeys' => array_map(static fn (Passkey $passkey): array => [
                'name' => $passkey->name(),
                'authenticator' => $passkey->aaguid(),
                'backed_up' => $passkey->isBackedUp(),
                'created_at' => self::date($passkey->createdAt()),
                'last_used_at' => self::date($passkey->lastUsedAt()),
            ], $this->passkeys?->forAccount($id) ?? []),
            'second_factors' => array_filter([
                'totp' => $totp instanceof TotpCredential ? ['created_at' => self::date($totp->createdAt()), 'confirmed_at' => self::date($totp->confirmedAt())] : null,
                'recovery_codes' => $codes instanceof RecoveryCodeSet ? ['created_at' => self::date($codes->createdAt()), 'remaining' => $codes->remaining()] : null,
            ]),
            'linked_identities' => array_map(static fn (LinkedIdentity $identity): array => [
                'provider' => $identity->provider(),
                'subject' => $identity->subject(),
                'linked_at' => self::date($identity->linkedAt()),
                'last_used_at' => self::date($identity->lastUsedAt()),
            ], $this->identities?->forAccount($id) ?? []),
            'consents' => array_map(static fn (Consent $consent): array => [
                'client' => $consent->clientId(),
                'scopes' => $consent->scopes(),
                'granted_at' => self::date($consent->grantedAt()),
            ], $this->clients?->consentsOf($id) ?? []),
            'tokens' => array_map(static fn (IssuedToken $token): array => [
                'client' => $token->clientId(),
                'kind' => $token->kind()->value,
                'scopes' => $token->scopes(),
                'issued_at' => self::date($token->issuedAt()),
                'expires_at' => self::date($token->expiresAt()),
            ], $this->grants?->activeFor($id) ?? []),
        ], static fn (array $part): bool => [] !== $part);
    }

    /**
     * Erases what the provider holds of the account, as the class says.
     *
     * @return bool whether the account was known
     */
    public function erase(string $accountId): bool
    {
        $account = $this->accounts->get($accountId);

        if (!$account instanceof Account) {
            return false;
        }

        $id = $account->id();
        $now = $this->clock->now();
        $this->sessions?->closeAll($account);

        if ($this->grants instanceof GrantRepository) {
            $this->forgetGrants($this->grants, $id, $now);
        }

        if ($this->clients instanceof ClientRepository) {
            foreach ($this->clients->consentsOf($id) as $consent) {
                $this->clients->removeConsent($consent);
            }
        }

        if ($this->passkeys instanceof PasskeyRepository) {
            foreach ($this->passkeys->forAccount($id) as $passkey) {
                $this->passkeys->remove($passkey);
            }
        }

        if ($this->secondFactors instanceof SecondFactorRepository) {
            $this->forgetSecondFactors($this->secondFactors, $id);
        }

        if ($this->identities instanceof LinkedIdentityRepository) {
            foreach ($this->identities->forAccount($id) as $identity) {
                $this->identities->remove($identity);
            }
        }

        foreach ($this->addresses->forAccount($id) as $address) {
            $this->addresses->remove($address);
        }

        $this->links?->revoke($account);
        $this->sessionStore?->forget($id);
        $erased = !$account->isErased();
        $account->erase($now);
        $this->accounts->save($account);

        if ($erased) {
            $this->journal->record(IdentityEventType::AccountErased, $id);
        }

        return true;
    }

    /**
     * The tables the erasure empties of the account's rows, those of the stores turned on.
     *
     * @return list<string>
     */
    public function deletedTables(): array
    {
        return array_keys(array_filter([
            AccountAddress::TABLE => true,
            AccountSession::TABLE => $this->sessionStore instanceof AccountSessionRepository,
            AuthorizationCode::TABLE => $this->grants instanceof GrantRepository,
            IssuedToken::TABLE => $this->grants instanceof GrantRepository,
            Consent::TABLE => $this->clients instanceof ClientRepository,
            Passkey::TABLE => $this->passkeys instanceof PasskeyRepository,
            TotpCredential::TABLE => $this->secondFactors instanceof SecondFactorRepository,
            RecoveryCodeSet::TABLE => $this->secondFactors instanceof SecondFactorRepository,
            LinkedIdentity::TABLE => $this->identities instanceof LinkedIdentityRepository,
            LinkToken::TABLE => true === $this->links?->isStored(),
        ]));
    }

    /**
     * Revokes the families of the tokens still active, their marks kept until the last of those tokens expires, so that
     * a refresh under way meanwhile finds its family revoked, then deletes every code and token of the account.
     */
    private function forgetGrants(GrantRepository $grants, string $accountId, DateTimeImmutable $now): void
    {
        $tokens = $grants->activeFor($accountId);

        if ([] !== $tokens) {
            $keepUntil = max(array_map(static fn (IssuedToken $token): DateTimeImmutable => $token->expiresAt(), $tokens));

            foreach (array_unique(array_map(static fn (IssuedToken $token): string => $token->family(), $tokens)) as $family) {
                $grants->revokeFamily($family, $now, $keepUntil);
            }
        }

        $grants->forget($accountId);
    }

    private function forgetSecondFactors(SecondFactorRepository $factors, string $accountId): void
    {
        $totp = $factors->totp($accountId);
        $codes = $factors->recoveryCodes($accountId);

        if ($totp instanceof TotpCredential) {
            $factors->remove($totp);
        }

        if ($codes instanceof RecoveryCodeSet) {
            $factors->remove($codes);
        }
    }

    private static function date(?DateTimeImmutable $date): ?string
    {
        return $date?->format(DateTimeInterface::ATOM);
    }
}
