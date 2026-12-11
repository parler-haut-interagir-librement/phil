<?php

declare(strict_types=1);

namespace Phil\WebmentionBundle\Infrastructure\Moderation;

use Phil\ModerationBundle\Application\Reasons;
use Phil\ModerationBundle\Application\Reports;
use Phil\ModerationBundle\Domain\Status\ReportSource;
use Phil\ModerationBundle\Domain\ValueObject\TargetReference;
use Phil\WebmentionBundle\Application\Event\MentionHeld;

/**
 * Puts each held mention in the queue of phil/moderation-bundle, as its sandbox does with the first post of a member:
 * a source the site does not trust yet is held the same way.
 */
final readonly class QueueHeldMention
{
    public function __construct(
        private Reports $reports,
    ) {
    }

    public function __invoke(MentionHeld $event): void
    {
        $this->reports->flag(TargetReference::of(MentionTarget::TYPE, $event->mention->id), ReportSource::Sandbox, Reasons::FIRST_POST);
    }
}
