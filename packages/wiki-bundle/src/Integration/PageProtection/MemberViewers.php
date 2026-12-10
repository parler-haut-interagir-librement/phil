<?php

declare(strict_types=1);

namespace Phil\WikiBundle\Integration\PageProtection;

use Override;
use Phil\ContentAccess\Viewer;

/**
 * The viewers when the application names none: a member with no role, or an anonymous visitor. The levels that only
 * read the member's features — a trust level, a membership — work with it; a level that asks for a role needs the
 * application's own viewers.
 */
final readonly class MemberViewers implements WikiViewersInterface
{
    #[Override]
    public function viewerOf(?string $member): Viewer
    {
        return null === $member ? Viewer::anonymous() : Viewer::member($member);
    }
}
