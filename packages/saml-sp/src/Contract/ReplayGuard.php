<?php

declare(strict_types=1);

namespace Phil\SamlSp\Contract;

use DateTimeImmutable;

/**
 * Remembers the assertions and the logout requests accepted until they expire, so that one sent again is refused. A guard shared by every
 * worker and every server of the application stops a replay on any of them.
 */
interface ReplayGuard
{
    /**
     * Whether this is the first use of the assertion, or of the logout request, of this issuer; it is remembered until
     * `$until`. SAML makes an ID unique among all the messages of an issuer, so the two share one space.
     */
    public function firstUse(string $issuer, string $assertionId, DateTimeImmutable $until): bool;
}
