<?php

declare(strict_types=1);

namespace Phil\IdentityProviderAppleBundle\Infrastructure\Signing;

use OpenSSLAsymmetricKey;
use Override;
use Phil\IdentityProviderAppleBundle\Application\Contract\TeamKeyInterface;
use Phil\IdentityProviderAppleBundle\Application\Es256Signature;
use Phil\IdentityProviderAppleBundle\Application\Exception\TeamKeyUnusable;
use SensitiveParameter;

/**
 * The team's key as Apple hands it over — the PEM of a `.p8` file —, given by Symfony secrets
 * (`%env(APPLE_TEAM_KEY)%`). It is read again at each signature, so that no key object outlives the signature, and
 * must be an ECDSA key on the P-256 curve; OpenSSL's DER signature is turned into JWS's R and S.
 */
final readonly class PemTeamKey implements TeamKeyInterface
{
    public function __construct(
        #[SensitiveParameter]
        private string $pem,
    ) {
    }

    #[Override]
    public function sign(#[SensitiveParameter] string $input): string
    {
        $key = openssl_pkey_get_private($this->pem);

        if (!$key instanceof OpenSSLAsymmetricKey || !$this->isP256($key)) {
            throw TeamKeyUnusable::key();
        }

        if (!openssl_sign($input, $der, $key, \OPENSSL_ALGO_SHA256) || !\is_string($der)) {
            throw TeamKeyUnusable::signature();
        }

        return Es256Signature::fromDer($der);
    }

    private function isP256(OpenSSLAsymmetricKey $key): bool
    {
        $details = openssl_pkey_get_details($key);

        return \is_array($details)
            && \OPENSSL_KEYTYPE_EC === ($details['type'] ?? null)
            && \is_array($details['ec'] ?? null)
            && 'prime256v1' === ($details['ec']['curve_name'] ?? null);
    }
}
