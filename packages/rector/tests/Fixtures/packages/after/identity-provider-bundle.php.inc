<?php

namespace App;

$algorithm = \Phil\IdentityProviderBundle\Domain\Jose\SigningAlgorithm::EdDSA;

return [
    \Phil\IdentityProviderBundle\Domain\WebAuthn\AuthenticatorData::class,
    \Phil\IdentityProviderBundle\Domain\WebAuthn\Cbor::class,
    \Phil\IdentityProviderBundle\Domain\WebAuthn\ClientData::class,
    \Phil\IdentityProviderBundle\Domain\WebAuthn\PublicKey::class,
    \Phil\IdentityProviderBundle\Domain\WebAuthn\VerifiedAssertion::class,
    \Phil\IdentityProviderBundle\Domain\Exception\InvalidValue::class,
];

?>
-----
<?php

namespace App;

$algorithm = \Phil\IdentityProviderBundle\Domain\Jose\SigningAlgorithm::Ed25519;

return [
    \Phil\Webauthn\AuthenticatorData::class,
    \Phil\Webauthn\Cbor::class,
    \Phil\Webauthn\ClientData::class,
    \Phil\Webauthn\PublicKey::class,
    \Phil\Webauthn\VerifiedAssertion::class,
    \Phil\Ddd\Exception\InvalidValue::class,
];

?>
