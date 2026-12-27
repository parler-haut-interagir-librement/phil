<?php

declare(strict_types=1);

namespace Phil\ContentExpiry\Publishing;

use Phil\ContentBundle\Application\Publication\Publication;
use Phil\ContentBundle\Domain\ValueObject\ContentReference;
use Phil\ContentExpiry\Contract\ExpiryStore;
use Phil\ContentExpiry\Exception\ContentChanged;
use Phil\ContentExpiry\Exception\ContentExpiryException;
use Phil\ContentExpiry\ExpiryPlanner;
use Phil\ContentExpiry\Record\ExpiryRecord;
use Phil\ContentExpiry\Rule\ExpiryRules;
use Phil\Ddd\Exception\DomainError;
use Phil\Publishing\PagePublished;
use Psr\Log\LoggerInterface;

/**
 * Follows a content from its publication, when its kind has a rule or the content a record of its own. The content is
 * online by then: what keeps it from being followed is logged, and `--track` tries again.
 */
final readonly class TrackPublishedContent
{
    public function __construct(
        private ExpiryPlanner $planner,
        private ExpiryRules $rules,
        private ExpiryStore $store,
        private ?LoggerInterface $logger = null,
    ) {
    }

    public function __invoke(PagePublished $event): void
    {
        try {
            $publication = Publication::of(ContentReference::fromString($event->ownerId), str_replace('-', '_', $event->locale));
        } catch (DomainError) {
            // A page of something else than phil/content-bundle.
            return;
        }

        if (!\in_array($publication->reference->resourceKey, $this->rules->kinds(), true) && !$this->store->find($publication) instanceof ExpiryRecord) {
            return;
        }

        try {
            $this->planner->track($publication);
        } catch (ContentChanged) {
            // Another request follows it already.
        } catch (ContentExpiryException $contentExpiryException) {
            $this->logger?->error('A published content is not followed.', ['content' => $event->ownerId, 'locale' => $event->locale, 'exception' => $contentExpiryException]);
        }
    }
}
