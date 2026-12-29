<?php

declare(strict_types=1);

namespace Phil\ContentBundle\Infrastructure\Scheduling;

use Override;
use Phil\ContentBundle\Application\Publication\ApprovedDrafts;
use Phil\ContentBundle\Application\Publication\Publication;
use Phil\ContentBundle\Application\Publication\ScheduledPublication;
use Phil\Resource\ResourceReference;
use Phil\ScheduledTransitionsBundle\Domain\Repository\ScheduledTransitionRepository;
use Phil\ScheduledTransitionsBundle\Infrastructure\Workflow\SubjectResolver;

/**
 * The `Publication` a scheduled transition names, for `phil/scheduled-transitions-bundle`'s workflow handler: it
 * applies the transition through the `phil_content_publication` workflow, which publishes or takes offline in a
 * transaction of its own, so nothing is left to save.
 *
 * While a `publish` planned through `PublicationSchedule` is pending, the publication names the draft approved for it. One
 * planned through the scheduler itself has no approved draft: the latest one goes online.
 */
final readonly class PublicationSubjects implements SubjectResolver
{
    public function __construct(
        private PublicationReferences $references,
        private ScheduledTransitionRepository $transitions,
        private ApprovedDrafts $approved,
    ) {
    }

    #[Override]
    public function resolve(ResourceReference $resource): ?object
    {
        $publication = $this->references->publicationOf($resource);

        if (!$publication instanceof Publication) {
            return null;
        }

        foreach ($this->transitions->pendingFor($resource) as $pending) {
            if (ScheduledPublication::PUBLISH === $pending->transition()) {
                return $this->approved->approvedFor($publication, $pending->id);
            }
        }

        return $publication;
    }

    #[Override]
    public function saved(object $subject): void
    {
        // The content is saved as it is published.
    }
}
