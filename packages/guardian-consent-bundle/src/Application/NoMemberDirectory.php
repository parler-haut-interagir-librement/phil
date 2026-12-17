<?php

declare(strict_types=1);

namespace Phil\GuardianConsentBundle\Application;

use Override;
use Phil\GuardianConsent\MemberId;
use Phil\GuardianConsentBundle\Application\Contract\MemberDirectory;

/**
 * The default directory, which knows nobody: the confirmation page names no member, and the handover notice is left
 * to a listener of `HandoverDue`.
 */
final readonly class NoMemberDirectory implements MemberDirectory
{
    #[Override]
    public function nameOf(MemberId $member): ?string
    {
        return null;
    }

    #[Override]
    public function addressOf(MemberId $member): ?string
    {
        return null;
    }
}
