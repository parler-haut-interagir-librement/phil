<?php

declare(strict_types=1);

namespace Phil\ForumBundle\Integration\Moderation;

use Override;
use Phil\ForumBundle\Application\Threads;
use Phil\ForumBundle\Domain\Contract\ForumRepositoryInterface;
use Phil\ForumBundle\Domain\Enum\Visibility;
use Phil\ForumBundle\Domain\Model\Thread;
use Phil\ModerationBundle\Application\Contract\ModerationTarget;
use Phil\ModerationBundle\Application\TargetView;
use Phil\ModerationBundle\Domain\Status\DecisionAction;
use Phil\ModerationBundle\Domain\ValueObject\MemberId;

/**
 * The threads in the queue of phil/moderation-bundle, under the type `forum.thread`: a report names the thread, and
 * the decision hides, shows or deletes it. Of a thread merged into another, the target is the
 * reply made of its opening, under the same identifier.
 */
final readonly class ForumThreadTarget implements ModerationTarget
{
    public const string TYPE = 'forum.thread';

    /** Who deletes a content, in the events, when the moderation queue does. */
    public const string BY = 'moderation';

    public function __construct(
        private ForumRepositoryInterface $repository,
        private Threads $threads,
        private ForumPostTarget $posts,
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
        $thread = $this->repository->find($id);

        if (null !== $thread?->mergedInto()) {
            return $this->posts->describe($id);
        }

        return $thread instanceof Thread ? new TargetView($thread->title(), $thread->body() ?? $thread->link(), null, MemberId::of($thread->author())) : null;
    }

    #[Override]
    public function apply(string $id, DecisionAction $action): void
    {
        $thread = $this->repository->find($id);

        if (!$thread instanceof Thread) {
            return;
        }

        if (null !== $thread->mergedInto()) {
            $this->posts->apply($id, $action);

            return;
        }

        match ($action) {
            DecisionAction::Approve, DecisionAction::Restore => $this->threads->apply($thread, Visibility::Visible),
            DecisionAction::Hide => $this->threads->apply($thread, Visibility::Hidden),
            DecisionAction::Remove => $this->threads->erase($thread, self::BY),
            DecisionAction::Dismiss, DecisionAction::Warn => null,
        };
    }
}
