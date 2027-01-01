<?php

declare(strict_types=1);

namespace Phil\GuardianConsentBundle\Application\Contract;

use Phil\GuardianConsent\MemberId;

/**
 * What the application tells of a member: the name the guardian reads on the confirmation page, and the address the
 * notice of the handover is sent to. The library keeps neither.
 */
interface MemberDirectory
{
    /**
     * @return string|null null to show no name
     */
    public function nameOf(MemberId $member): ?string;

    /**
     * @return string|null null when the member has no address: no notice is mailed, `HandoverDue` is still dispatched, and
     *                     the sweep asks again at each run
     */
    public function addressOf(MemberId $member): ?string;
}
