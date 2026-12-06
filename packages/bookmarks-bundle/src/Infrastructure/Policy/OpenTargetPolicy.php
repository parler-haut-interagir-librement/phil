<?php

declare(strict_types=1);

namespace Phil\BookmarksBundle\Infrastructure\Policy;

use Override;
use Phil\BookmarksBundle\Application\Contract\TargetPolicyInterface;
use Phil\BookmarksBundle\Domain\ValueObject\Target;

/**
 * The policy of an application whose targets are all public: anyone bookmarks any target, and anyone sees it in a
 * shared list. Replace it as soon as one target is not public.
 */
final readonly class OpenTargetPolicy implements TargetPolicyInterface
{
    #[Override]
    public function canBookmark(string $member, Target $target): bool
    {
        return true;
    }

    #[Override]
    public function canSee(?string $viewer, Target $target): bool
    {
        return true;
    }
}
