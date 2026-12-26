<?php

declare(strict_types=1);

namespace Phil\IdentityProviderBundle\Application;

use Phil\IdentityProviderBundle\Domain\Contract\AccountAddressRepository;
use Phil\IdentityProviderBundle\Domain\Contract\ClientRepository;
use Phil\IdentityProviderBundle\Domain\Contract\LinkedIdentityRepository;
use Phil\IdentityProviderBundle\Domain\Contract\PasskeyRepository;
use Phil\IdentityProviderBundle\Domain\Contract\SecondFactorRepository;
use Phil\IdentityProviderBundle\Domain\Model\Totp\RecoveryCodeSet;
use Phil\IdentityProviderBundle\Domain\Model\Totp\TotpCredential;

/**
 * What opens an account beside its password, or was allowed from it: passkeys, second factors, linked identities,
 * other addresses and consents, each store of a module turned on.
 */
final readonly class SignInMethods
{
    public function __construct(
        private AccountAddressRepository $addresses,
        private ?PasskeyRepository $passkeys = null,
        private ?SecondFactorRepository $secondFactors = null,
        private ?LinkedIdentityRepository $identities = null,
        private ?ClientRepository $clients = null,
    ) {
    }

    /**
     * @return array<string, int> how many of each kind the account has, the kinds it has none of left out
     */
    public function countOf(string $accountId): array
    {
        return array_filter([
            'passkeys' => \count($this->passkeys?->forAccount($accountId) ?? []),
            'totp' => true === $this->secondFactors?->totp($accountId)?->isConfirmed() ? 1 : 0,
            'recovery_codes' => $this->secondFactors?->recoveryCodes($accountId)?->remaining() ?? 0,
            'identities' => \count($this->identities?->forAccount($accountId) ?? []),
            'addresses' => \count($this->addresses->forAccount($accountId)),
            'consents' => \count($this->clients?->consentsOf($accountId) ?? []),
        ], static fn (int $count): bool => $count > 0);
    }

    /**
     * @return array<string, int> how many of each kind were removed, the kinds the account had none of left out
     */
    public function removeAll(string $accountId): array
    {
        $removed = ['passkeys' => 0, 'totp' => 0, 'recovery_codes' => 0, 'identities' => 0, 'addresses' => 0, 'consents' => 0];

        if ($this->clients instanceof ClientRepository) {
            foreach ($this->clients->consentsOf($accountId) as $consent) {
                $this->clients->removeConsent($consent);
                ++$removed['consents'];
            }
        }

        if ($this->passkeys instanceof PasskeyRepository) {
            foreach ($this->passkeys->forAccount($accountId) as $passkey) {
                $this->passkeys->remove($passkey);
                ++$removed['passkeys'];
            }
        }

        if ($this->secondFactors instanceof SecondFactorRepository) {
            $totp = $this->secondFactors->totp($accountId);
            $codes = $this->secondFactors->recoveryCodes($accountId);

            if ($totp instanceof TotpCredential) {
                $this->secondFactors->remove($totp);
                ++$removed['totp'];
            }

            if ($codes instanceof RecoveryCodeSet) {
                $this->secondFactors->remove($codes);
                ++$removed['recovery_codes'];
            }
        }

        if ($this->identities instanceof LinkedIdentityRepository) {
            foreach ($this->identities->forAccount($accountId) as $identity) {
                $this->identities->remove($identity);
                ++$removed['identities'];
            }
        }

        foreach ($this->addresses->forAccount($accountId) as $address) {
            $this->addresses->remove($address);
            ++$removed['addresses'];
        }

        return array_filter($removed, static fn (int $count): bool => $count > 0);
    }
}
