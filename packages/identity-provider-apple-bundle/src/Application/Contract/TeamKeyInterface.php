<?php

declare(strict_types=1);

namespace Phil\IdentityProviderAppleBundle\Application\Contract;

use Phil\IdentityProviderAppleBundle\Application\Exception\TeamKeyUnusable;

/**
 * The private key of the team at Apple, which signs the client secret: an ECDSA key on the P-256 curve. `PemTeamKey`
 * reads it from Symfony secrets; a key kept in a KMS or an HSM is another implementation, given as
 * `team_key_service`, that never hands the key over.
 */
interface TeamKeyInterface
{
    /**
     * The ES256 signature of the input, as JWS carries it (RFC 7518, 3.4): R and S, 32 bytes each, 64 in all.
     * `Es256Signature::fromDer()` turns the DER signature most key stores give into this form.
     *
     * @throws TeamKeyUnusable when the key cannot sign
     */
    public function sign(string $input): string;
}
