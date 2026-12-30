<?php

declare(strict_types=1);

namespace Phil\CertificatesBundle\Domain\Contract;

use Phil\CertificatesBundle\Domain\Model\Certificate;
use Phil\CertificatesBundle\Domain\Model\LearningActivity;
use Phil\CertificatesBundle\Domain\ValueObject\MemberId;

/**
 * The certificates and the activities of one member, for their access and erasure requests.
 */
interface MemberRecords
{
    /**
     * The certificates that name the member as their holder, the first awarded first.
     *
     * @return list<Certificate>
     */
    public function certificatesOf(MemberId $member): array;

    /**
     * @return list<LearningActivity> the first completed first
     */
    public function activitiesOf(MemberId $member): array;

    /**
     * Deletes the member's activities, and empties their certificates of the name, the credential, the holder, the
     * reason of the revocation and the completion, in one change. The row of a certificate stays, off the lists, with
     * its index in the status list and its revocation: an index given again would speak for the credential its holder
     * still has.
     */
    public function erase(MemberId $member): void;
}
