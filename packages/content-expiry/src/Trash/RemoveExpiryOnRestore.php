<?php

declare(strict_types=1);

namespace Phil\ContentExpiry\Trash;

use Phil\ContentBundle\Domain\Content\ContentRoot;
use Phil\ContentBundle\Domain\Repository\ContentRootRepository;
use Phil\ContentExpiry\Expiration;
use Phil\TrashBundle\Application\Event\ResourceRestored;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Removes the expiry date of a content that comes back from the trash, in each language: the date that sent it there would
 * keep it from being published. The content is back by then: what keeps its date in place is logged.
 */
final readonly class RemoveExpiryOnRestore
{
    public function __construct(
        private Expiration $expiration,
        private ContentRootRepository $roots,
        private ?LoggerInterface $logger = null,
    ) {
    }

    public function __invoke(ResourceRestored $event): void
    {
        if (!$event->resource instanceof ContentRoot) {
            return;
        }

        try {
            $this->expiration->restored($this->roots->referenceOf($event->resource));
        } catch (Throwable $throwable) {
            $this->logger?->error('A restored content kept its expiry date.', ['content' => $event->item->resource()->toString(), 'exception' => $throwable]);
        }
    }
}
