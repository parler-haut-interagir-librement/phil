<?php

declare(strict_types=1);

namespace Phil\RoadmapBundle\Infrastructure\Listener;

use Phil\IdeasBundle\Domain\Event\IdeaDeleted;
use Phil\IdeasBundle\Domain\Event\IdeaMerged;
use Phil\IdeasBundle\Domain\Event\IdeaSupported;
use Phil\IdeasBundle\Domain\Event\SupportWithdrawn;
use Phil\RoadmapBundle\Application\Links;

/**
 * Keeps the counts of the roadmap in step with the idea box: a support given or withdrawn counts the item of its idea
 * again, a merge hands the item of the duplicate to the idea it was merged into, a deleted idea leaves its item.
 * Registered on the events of phil/ideas-bundle when `phil_roadmap.listen_to_ideas` is on.
 */
final readonly class IdeaEventsListener
{
    public function __construct(
        private Links $links,
    ) {
    }

    public function onSupport(IdeaSupported|SupportWithdrawn $event): void
    {
        $this->links->supportsChanged($event->ideaId);
    }

    public function onMerge(IdeaMerged $event): void
    {
        $this->links->merged($event->ideaId, $event->intoId);
    }

    public function onDelete(IdeaDeleted $event): void
    {
        $this->links->deleted($event->ideaId);
    }
}
