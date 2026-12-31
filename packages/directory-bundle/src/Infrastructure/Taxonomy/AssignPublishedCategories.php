<?php

declare(strict_types=1);

namespace Phil\DirectoryBundle\Infrastructure\Taxonomy;

use Phil\ContentBundle\Domain\Repository\ContentRootRepository;
use Phil\ContentBundle\Domain\Repository\DimensionContentRepository;
use Phil\DirectoryBundle\Application\Contract\GenreCategories;
use Phil\DirectoryBundle\Application\Genres;
use Phil\DirectoryBundle\Domain\Capability\GenreDataCapable;
use Phil\DirectoryBundle\Domain\Model\Listing;
use Phil\DirectoryBundle\Domain\Model\ListingDimension;
use Symfony\Component\Workflow\Event\CompletedEvent;

/**
 * Puts a listing in the categories of the version that goes online, whoever publishes it — the directory, the
 * administration of content-bundle, a schedule —, in the transaction that does.
 */
final readonly class AssignPublishedCategories
{
    public const string EVENT = 'workflow.phil_content.completed.publish';

    public function __construct(
        private Genres $genres,
        private GenreCategories $categories,
        private ContentRootRepository $roots,
        private DimensionContentRepository $rows,
    ) {
    }

    public function __invoke(CompletedEvent $event): void
    {
        $row = $event->getSubject();
        $listing = $row instanceof ListingDimension ? $row->root() : null;

        if (!$row instanceof ListingDimension || !$listing instanceof Listing) {
            return;
        }

        $branch = $this->genres->find((string) $listing->genre())?->categories;

        if (null === $branch) {
            return;
        }

        $shared = $this->rows->find($listing, $row->dimension()->unlocalizedCounterpart());
        $this->categories->assign($branch, $this->roots->referenceOf($listing), $shared instanceof GenreDataCapable ? $shared->getCategories() : []);
    }
}
