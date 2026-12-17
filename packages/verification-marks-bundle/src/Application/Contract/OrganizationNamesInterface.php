<?php

declare(strict_types=1);

namespace Phil\VerificationMarksBundle\Application\Contract;

use Phil\VerificationMarks\SubjectRef;

/**
 * The name of the organization a membership mark names, shown in its place of the organization's key. The bundle gives
 * one on phil/organizations-bundle when it is installed; an application names its own in
 * `phil_verification_marks.organizations.names`.
 */
interface OrganizationNamesInterface
{
    /**
     * The organization's name, or null when it knows none: the mark then shows the key.
     */
    public function nameOf(SubjectRef $organization): ?string;
}
