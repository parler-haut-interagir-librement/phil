<?php

declare(strict_types=1);

namespace Phil\WebmentionBundle\Infrastructure\Moderation;

use Override;
use Phil\ModerationBundle\Application\Contract\ModerationTarget;
use Phil\ModerationBundle\Application\TargetView;
use Phil\ModerationBundle\Domain\Status\DecisionAction;
use Phil\WebmentionBundle\Application\Mentions;
use Phil\WebmentionBundle\Domain\Mention;

/**
 * The mentions as a target of phil/moderation-bundle: a held mention waits in its one queue, and the moderator's
 * decision comes back here. Approving or restoring shows the mention; hiding or removing refuses it, so that the same
 * source sending it again is not shown either. A mention rejected or gone no longer exists for the queue.
 */
final readonly class MentionTarget implements ModerationTarget
{
    public const string TYPE = 'webmention';

    public function __construct(
        private Mentions $mentions,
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
        $mention = $this->mentions->find($id);

        if (!$mention instanceof Mention || $mention->status->isDiscarded()) {
            return null;
        }

        return new TargetView(
            mb_substr('Webmention from '.$mention->source->display(), 0, TargetView::MAX_TITLE_LENGTH),
            '' === $mention->content ? $mention->author?->name : $mention->content,
            $mention->source->toString(),
        );
    }

    #[Override]
    public function apply(string $id, DecisionAction $action): void
    {
        match ($action) {
            DecisionAction::Approve, DecisionAction::Restore => $this->mentions->decide($id, true),
            DecisionAction::Hide, DecisionAction::Remove => $this->mentions->decide($id, false),
            DecisionAction::Dismiss, DecisionAction::Warn => null,
        };
    }
}
