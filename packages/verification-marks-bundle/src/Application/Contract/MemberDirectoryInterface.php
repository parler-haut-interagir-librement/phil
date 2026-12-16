<?php

declare(strict_types=1);

namespace Phil\VerificationMarksBundle\Application\Contract;

/**
 * The members as the pages know them: the one signed in, and the one a verifier names in a form. Both are the stable
 * identifiers the application gives its members, never an email address, as phil/verification-marks takes them.
 */
interface MemberDirectoryInterface
{
    /**
     * The member signed in, or null for a visitor.
     */
    public function current(): ?string;

    /**
     * The member a verifier named in a form — a handle, a username, whatever the application lets them type —, or null
     * when it names nobody.
     */
    public function find(string $entered): ?string;
}
