<?php

declare(strict_types=1);

namespace Phil\GuardianConsentBundle\Application\Contract;

use Phil\GuardianConsent\GuardianId;

/**
 * The stable identifier of the guardian an address reaches. The library copies it into every proof and refuses an
 * address as an identifier, so that a proof never holds an address: the same address always gives the same one.
 */
interface GuardianIdentifiers
{
    public function of(string $email): GuardianId;
}
