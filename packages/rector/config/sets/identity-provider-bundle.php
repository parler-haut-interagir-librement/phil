<?php

declare(strict_types=1);

use Phil\Ddd\Exception\InvalidValue;
use Phil\IdentityProviderBundle\Domain\Jose\SigningAlgorithm;
use Phil\Webauthn\AuthenticatorData;
use Phil\Webauthn\Cbor;
use Phil\Webauthn\ClientData;
use Phil\Webauthn\PublicKey;
use Phil\Webauthn\VerifiedAssertion;
use Rector\Config\RectorConfig;
use Rector\Renaming\Rector\ClassConstFetch\RenameClassConstFetchRector;
use Rector\Renaming\Rector\Name\RenameClassRector;
use Rector\Renaming\ValueObject\RenameClassConstFetch;

return static function (RectorConfig $rectorConfig): void {
    // 0.5: the algorithm takes the name RFC 9864 gives it.
    $rectorConfig->ruleWithConfigurationComposerVersionBound(RenameClassConstFetchRector::class, [
        new RenameClassConstFetch(SigningAlgorithm::class, 'EdDSA', 'Ed25519'),
    ], 'phil/identity-provider-bundle', '>=0.5');

    // 0.6: the verification of a passkey moved to phil/webauthn.
    $rectorConfig->ruleWithConfigurationComposerVersionBound(RenameClassRector::class, [
        'Phil\IdentityProviderBundle\Domain\WebAuthn\AuthenticatorData' => AuthenticatorData::class,
        'Phil\IdentityProviderBundle\Domain\WebAuthn\Cbor' => Cbor::class,
        'Phil\IdentityProviderBundle\Domain\WebAuthn\ClientData' => ClientData::class,
        'Phil\IdentityProviderBundle\Domain\WebAuthn\PublicKey' => PublicKey::class,
        'Phil\IdentityProviderBundle\Domain\WebAuthn\VerifiedAssertion' => VerifiedAssertion::class,
    ], 'phil/identity-provider-bundle', '>=0.6');

    // 0.8: a refused value throws the exception of phil/ddd.
    $rectorConfig->ruleWithConfigurationComposerVersionBound(RenameClassRector::class, [
        'Phil\IdentityProviderBundle\Domain\Exception\InvalidValue' => InvalidValue::class,
    ], 'phil/identity-provider-bundle', '>=0.8');
};
