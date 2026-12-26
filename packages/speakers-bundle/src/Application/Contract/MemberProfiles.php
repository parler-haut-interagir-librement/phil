<?php

declare(strict_types=1);

namespace Phil\SpeakersBundle\Application\Contract;

use Phil\Resource\ResourceReference;
use Phil\SpeakersBundle\Domain\ValueObject\SpeakerProfile;

/**
 * The profile a member already has: the one of `phil/profiles-bundle`, or of another site that shares its accounts.
 */
interface MemberProfiles
{
    /**
     * What the member shows to everyone, `null` without a public profile. Never return a part kept from the public: a
     * speaker's profile is read by the organisers and shown in the programme.
     */
    public function publicProfile(ResourceReference $account): ?SpeakerProfile;
}
