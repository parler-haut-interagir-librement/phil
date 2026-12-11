<?php

declare(strict_types=1);

namespace Phil\GalleryBundle\Infrastructure\Moderation;

use Override;
use Phil\GalleryBundle\Application\Contract\ContributionScreen;
use Phil\GalleryBundle\Domain\Model\Photo;
use Phil\ModerationBundle\Application\ScreeningVerdict;
use Phil\ModerationBundle\Application\Submissions;
use Phil\ModerationBundle\Domain\ValueObject\MemberId;
use Phil\ModerationBundle\Domain\ValueObject\TargetReference;

/**
 * Each contribution handed to phil/moderation-bundle as a new content: the watched words read its caption, the
 * sandbox of the first post holds it in the queue, and a blocked one is refused. Whatever the queue does, the photo
 * still waits for an editor or a moderator to approve it.
 */
final readonly class ModeratedContributions implements ContributionScreen
{
    public function __construct(
        private Submissions $submissions,
    ) {
    }

    #[Override]
    public function admits(Photo $photo, string $member): bool
    {
        $submission = $this->submissions->submit(TargetReference::of(GalleryModerationTarget::TYPE, $photo->id()), MemberId::of($member), $photo->caption());

        return ScreeningVerdict::Block !== $submission->verdict;
    }
}
