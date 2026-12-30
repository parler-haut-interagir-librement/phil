<?php

declare(strict_types=1);

namespace Phil\MentionsBundle\Domain\Contract;

use Phil\MentionsBundle\Domain\Model\RecordedMention;
use Phil\Resource\ResourceReference;

/**
 * Every mention that names one member, for their access and erasure requests. A port of its own, so that an
 * application's `MentionRepository` written before it still works.
 */
interface MemberMentions
{
    /**
     * The mentions of the member, those they wrote and those on their own page, oldest first.
     *
     * @return list<RecordedMention>
     */
    public function naming(ResourceReference $member): array;

    /**
     * Deletes the mentions of the member and those on their own page, and gives those they wrote to a stand-in, in one
     * change.
     */
    public function eraseMember(ResourceReference $member, ResourceReference $standIn): void;
}
