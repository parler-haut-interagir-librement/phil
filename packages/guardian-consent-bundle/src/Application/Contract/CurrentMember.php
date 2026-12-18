<?php

declare(strict_types=1);

namespace Phil\GuardianConsentBundle\Application\Contract;

use Phil\GuardianConsent\MemberId;

/**
 * The member signed in, who asks a guardian's consent or confirms their own choices on the bundle's pages.
 */
interface CurrentMember
{
    /**
     * @return MemberId|null null when nobody is signed in, or when the person signed in cannot be a member
     */
    public function current(): ?MemberId;
}
