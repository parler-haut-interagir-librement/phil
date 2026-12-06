<?php

declare(strict_types=1);

namespace Phil\ForumBundle\Integration\Moderation;

use Override;
use Phil\ForumBundle\Application\Replies;
use Phil\ForumBundle\Domain\Contract\ForumRepositoryInterface;
use Phil\ForumBundle\Domain\Enum\Visibility;
use Phil\ForumBundle\Domain\Model\Post;
use Phil\ForumBundle\Domain\Model\Thread;
use Phil\ModerationBundle\Application\Contract\ModerationTarget;
use Phil\ModerationBundle\Application\TargetView;
use Phil\ModerationBundle\Domain\Status\DecisionAction;
use Phil\ModerationBundle\Domain\ValueObject\MemberId;

/**
 * The replies in the queue of phil/moderation-bundle, under the type `forum.post`: a report names the reply, and the
 * decision hides, shows or deletes it.
 */
final readonly class ForumPostTarget implements ModerationTarget
{
    public const string TYPE = 'forum.post';

    public function __construct(
        private ForumRepositoryInterface $repository,
        private Replies $replies,
    ) {
    }

    #[Override]
    public function type(): string
    {
        return self::TYPE;
    }

    #[Override]
    public function describe(string $id): ?TargetView
    {
        $post = $this->repository->findPost($id);
        $thread = $post instanceof Post ? $this->repository->find($post->threadId()) : null;

        return !$post instanceof Post || !$thread instanceof Thread ? null : new TargetView($thread->title(), $post->body(), null, MemberId::of($post->author()));
    }

    #[Override]
    public function apply(string $id, DecisionAction $action): void
    {
        $post = $this->repository->findPost($id);

        if (!$post instanceof Post) {
            return;
        }

        match ($action) {
            DecisionAction::Approve, DecisionAction::Restore => $this->replies->apply($post, Visibility::Visible),
            DecisionAction::Hide => $this->replies->apply($post, Visibility::Hidden),
            DecisionAction::Remove => $this->replies->erase($post, ForumThreadTarget::BY),
            DecisionAction::Dismiss, DecisionAction::Warn => null,
        };
    }
}
