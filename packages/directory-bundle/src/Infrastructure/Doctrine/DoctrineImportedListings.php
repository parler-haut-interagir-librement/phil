<?php

declare(strict_types=1);

namespace Phil\DirectoryBundle\Infrastructure\Doctrine;

use Doctrine\ORM\EntityManagerInterface;
use Override;
use Phil\ContentBundle\Domain\ValueObject\ContentReference;
use Phil\DirectoryBundle\Application\Contract\ImportedListings;
use Phil\DirectoryBundle\Application\Directory;
use Phil\DirectoryBundle\Domain\Model\Listing;

/**
 * `ImportedListings` on the Doctrine ORM.
 */
final readonly class DoctrineImportedListings implements ImportedListings
{
    public function __construct(
        private EntityManagerInterface $entityManager,
    ) {
    }

    #[Override]
    public function find(string $key): ?ContentReference
    {
        $listing = $this->entityManager->getRepository(Listing::class)->findOneBy(['importKey' => $key]);

        return $listing instanceof Listing ? ContentReference::of(Directory::RESOURCE_KEY, $listing->id()->toString()) : null;
    }

    #[Override]
    public function release(): void
    {
        $this->entityManager->clear();
    }
}
