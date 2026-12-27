<?php

declare(strict_types=1);

namespace Phil\ContentExpiry\Scheduling;

use Override;
use Phil\ContentBundle\Application\Publication\Publication;
use Phil\ContentBundle\Infrastructure\Scheduling\PublicationReferences;
use Phil\ContentExpiry\Contract\ContentInspector;
use Phil\ContentExpiry\Contract\ExpirySchedule;
use Phil\ContentExpiry\Exception\ContentGone;
use Phil\ContentExpiry\Exception\NothingToExpire;
use Phil\ContentExpiry\Expiration;
use Phil\Resource\ResourceReference;
use Phil\ScheduledTransitionsBundle\Application\TransitionHandler;
use Phil\ScheduledTransitionsBundle\Domain\Exception\StaleTransition;

/**
 * Applies `expire`, and closes any transition planned for a content deleted since: without it, the publication of a
 * deleted page fails until its attempts are spent, and nobody knows why. It must come before the handler over
 * `symfony/workflow`, which takes every transition of a publication.
 */
final readonly class ExpiryTransitionHandler implements TransitionHandler
{
    public function __construct(
        private PublicationReferences $references,
        private ContentInspector $inspector,
        private Expiration $expiration,
    ) {
    }

    #[Override]
    public function supports(ResourceReference $resource, string $transition): bool
    {
        $publication = $this->references->publicationOf($resource);

        return $publication instanceof Publication && (ExpirySchedule::EXPIRE === $transition || null === $this->inspector->inspect($publication));
    }

    #[Override]
    public function apply(ResourceReference $resource, string $transition): void
    {
        $publication = $this->references->publicationOf($resource);

        if (!$publication instanceof Publication) {
            return;
        }

        try {
            // The transition being applied must stay pending until the scheduler classes it.
            if ($this->expiration->closeIfGone($publication, cancelPlans: false)) {
                throw ContentGone::named($resource->toString());
            }

            $this->expiration->expire($publication);
        } catch (ContentGone|NothingToExpire $reason) {
            throw new StaleTransition($reason->getMessage(), previous: $reason);
        }
    }
}
