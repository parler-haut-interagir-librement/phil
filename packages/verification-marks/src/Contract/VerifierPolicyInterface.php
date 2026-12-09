<?php

declare(strict_types=1);

namespace Phil\VerificationMarks\Contract;

use Phil\VerificationMarks\SubjectRef;

/**
 * Whom the application trusts to give a mark, as each Bluesky application chooses its verifiers. A refusal is told
 * without a reason.
 */
interface VerifierPolicyInterface
{
    /**
     * Whether the member may grant a mark to the subject, declare it automated, or revoke such a mark.
     */
    public function mayGrant(string $member, SubjectRef $subject): bool;

    /**
     * Whether the member may speak for the organization: recognize its members, or revoke such a recognition.
     */
    public function mayRecognize(string $member, SubjectRef $organization): bool;
}
