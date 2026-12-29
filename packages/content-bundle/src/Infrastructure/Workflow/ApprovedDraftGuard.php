<?php

declare(strict_types=1);

namespace Phil\ContentBundle\Infrastructure\Workflow;

use Phil\ContentBundle\Application\Publication\ApprovedDrafts;
use Phil\ContentBundle\Application\Publication\Publication;
use Symfony\Component\Workflow\Event\GuardEvent;

/**
 * Refuses the `publish` of a `Publication` whose draft is no longer the one it names, so that a scheduler finds the
 * transition stale rather than failing, and does not try it again.
 */
final readonly class ApprovedDraftGuard
{
    public const string EVENT = 'workflow.phil_content_publication.guard.publish';

    public function __construct(private ApprovedDrafts $approved)
    {
    }

    public function __invoke(GuardEvent $event): void
    {
        $publication = $event->getSubject();

        if ($publication instanceof Publication && !$this->approved->holds($publication)) {
            $event->setBlocked(true, 'The draft changed since its publication was approved.');
        }
    }
}
