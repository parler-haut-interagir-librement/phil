<?php

declare(strict_types=1);

namespace Phil\ContentExpiry\Workflow;

use Phil\ContentBundle\Application\Publication\Publication;
use Phil\ContentBundle\Domain\Content\DimensionContent;
use Phil\ContentBundle\Domain\Repository\ContentRootRepository;
use Phil\ContentExpiry\Visibility;
use Phil\LocaleDimensions\Locale;
use Symfony\Component\Workflow\Event\GuardEvent;
use Symfony\Component\Workflow\TransitionBlocker;

/**
 * Keeps a content from being published before the end of its embargo, or after an expiry that hides it: its date is moved
 * or removed first. It guards both workflows of phil/content-bundle: the one a schedule applies, and the one under
 * `ContentManager::publish()`, which its administration and its commands call.
 */
final readonly class EmbargoGuard
{
    public const string EVENT = 'workflow.phil_content_publication.guard.publish';

    public const string DRAFT_EVENT = 'workflow.phil_content.guard.publish';

    public const string BLOCKED = 'phil_content_expiry.dates';

    public function __construct(
        private Visibility $visibility,
        private ContentRootRepository $roots,
    ) {
    }

    public function __invoke(GuardEvent $event): void
    {
        $publication = $this->publicationOf($event->getSubject());

        if ($publication instanceof Publication && !$this->visibility->isVisible($publication)) {
            $event->addTransitionBlocker(new TransitionBlocker('The embargo or the expiry date of the content does not allow it to be published now.', self::BLOCKED));
        }
    }

    private function publicationOf(object $subject): ?Publication
    {
        if ($subject instanceof Publication) {
            return $subject;
        }

        if (!$subject instanceof DimensionContent) {
            return null;
        }

        $locale = $subject->dimension()->locale;

        return $locale instanceof Locale ? Publication::of($this->roots->referenceOf($subject->root()), $locale) : null;
    }
}
