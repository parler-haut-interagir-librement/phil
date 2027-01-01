<?php

declare(strict_types=1);

namespace Phil\DirectoryBundle\Infrastructure\Search;

use Doctrine\ORM\EntityManagerInterface;
use Override;
use Phil\ContentBundle\Infrastructure\Doctrine\RootIdentifiers;
use Phil\ContentBundle\Infrastructure\Search\ContentDocumentProvider;
use Phil\DirectoryBundle\Application\Directory;
use Phil\DirectoryBundle\Domain\Model\Listing;
use Phil\DirectoryBundle\Domain\ValueObject\ListingId;
use Phil\SearchBundle\Application\Contract\VisibleDocuments;
use Phil\SearchBundle\Application\DocumentProvider;
use Phil\SearchBundle\Domain\ValueObject\Document;

/**
 * Leaves out of the site's search, at each search, the listings their author withdrew from the lists of the site.
 *
 * The documents themselves are those of content-bundle: the choice of the author is the listing's and not a version's, so
 * it changes without a publication, and the index does not learn of it.
 */
final readonly class VisibleListings implements DocumentProvider, VisibleDocuments
{
    public function __construct(
        private ContentDocumentProvider $contents,
        private EntityManagerInterface $entityManager,
    ) {
    }

    #[Override]
    public function visible(array $ids): array
    {
        $listings = [];

        foreach ($ids as $id) {
            // The identifier of a content's document: its kind, its own identifier, a UUID, and its locale.
            if (1 === preg_match('/\A'.Directory::RESOURCE_KEY.'-([0-9a-f-]{36})-/', $id, $match)) {
                $listings[$id] = $match[1];
            }
        }

        $listed = $this->listed(array_values($listings));

        return array_values(array_filter($ids, static fn (string $id): bool => !isset($listings[$id]) || \in_array($listings[$id], $listed, true)));
    }

    #[Override]
    public function index(): string
    {
        return $this->contents->index();
    }

    #[Override]
    public function supports(object $resource): bool
    {
        return false;
    }

    #[Override]
    public function document(object $resource): ?Document
    {
        return null;
    }

    #[Override]
    public function id(object $resource): string
    {
        return '';
    }

    #[Override]
    public function all(): iterable
    {
        return [];
    }

    /**
     * @param list<string> $ids
     *
     * @return list<string>
     */
    private function listed(array $ids): array
    {
        $identifiers = new RootIdentifiers($this->entityManager);
        [$values, $type] = $identifiers->bindable(Listing::class, array_values(array_filter(
            array_map(static fn (string $id): mixed => $identifiers->fromString(Listing::class, $id), $ids),
            static fn (mixed $identifier): bool => null !== $identifier,
        )));

        if ([] === $values) {
            return [];
        }

        /** @var list<array{id: ListingId}> $found */
        $found = $this->entityManager->createQueryBuilder()
            ->select('listing.id')
            ->from(Listing::class, 'listing')
            ->where('listing.id IN (:ids)')
            ->andWhere('listing.siteListed = true')
            ->andWhere('listing.hidden = false')
            ->setParameter('ids', $values, $type)
            ->getQuery()
            ->getArrayResult();

        return array_map(static fn (array $row): string => $row['id']->toString(), $found);
    }
}
