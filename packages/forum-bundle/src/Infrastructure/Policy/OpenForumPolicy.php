<?php

declare(strict_types=1);

namespace Phil\ForumBundle\Infrastructure\Policy;

use Override;
use Phil\ForumBundle\Application\Contract\ForumPolicyInterface;
use Phil\ForumBundle\Domain\Enum\ForumAction;

/**
 * Every member reads, starts threads, replies and votes everywhere. The moderators are the members listed for every
 * forum, and those listed for a forum, who moderate the forums under it too.
 */
final readonly class OpenForumPolicy implements ForumPolicyInterface
{
    /**
     * @param list<string>                $moderators      the members who moderate every forum
     * @param array<string, list<string>> $forumModerators the members who moderate a forum and those under it, by key
     */
    public function __construct(
        private array $moderators = [],
        private array $forumModerators = [],
    ) {
    }

    #[Override]
    public function refusal(ForumAction $action, string $member, array $path): ?string
    {
        return null;
    }

    #[Override]
    public function moderates(string $member, array $path): bool
    {
        if (\in_array($member, $this->moderators, true)) {
            return true;
        }

        return array_any($path, fn (string $forum): bool => \in_array($member, $this->forumModerators[$forum] ?? [], true));
    }
}
