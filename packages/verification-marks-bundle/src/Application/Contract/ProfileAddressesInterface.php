<?php

declare(strict_types=1);

namespace Phil\VerificationMarksBundle\Application\Contract;

use Phil\VerificationMarks\SubjectRef;

/**
 * The absolute address of a subject's profile on this application: the address a site must link back to with
 * `rel="me"` for its link to be confirmed.
 */
interface ProfileAddressesInterface
{
    /**
     * @return string|null null when the subject has no public profile, which no site can then link back to
     */
    public function of(SubjectRef $subject): ?string;
}
