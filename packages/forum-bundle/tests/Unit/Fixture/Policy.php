<?php

declare(strict_types=1);

namespace Phil\ForumBundle\Tests\Unit\Fixture;

use Override;
use Phil\ForumBundle\Application\Contract\ForumPolicyInterface;
use Phil\ForumBundle\Domain\Enum\ForumAction;

/**
 * "mod" moderates every forum, "tutor" the forum "course" and those under it; "banned" is refused everything,
 * "quiet" may read but not reply, and the forum "staff" is read by its moderators only. The paths asked are kept.
 */
final class Policy implements ForumPolicyInterface
{
    /** @var list<list<string>> */
    public array $paths = [];

    #[Override]
    public function refusal(ForumAction $action, string $member, array $path): ?string
    {
        $this->paths[] = $path;

        return match (true) {
            'banned' === $member => 'You are banned.',
            'quiet' === $member && ForumAction::Read !== $action => 'You only read.',
            \in_array('staff', $path, true) && !$this->moderates($member, $path) => 'Staff only.',
            default => null,
        };
    }

    #[Override]
    public function moderates(string $member, array $path): bool
    {
        return 'mod' === $member || ('tutor' === $member && \in_array('course', $path, true));
    }
}
