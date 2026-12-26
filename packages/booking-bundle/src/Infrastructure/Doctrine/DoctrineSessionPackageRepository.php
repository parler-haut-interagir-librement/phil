<?php

declare(strict_types=1);

namespace Phil\BookingBundle\Infrastructure\Doctrine;

use Doctrine\ORM\EntityManagerInterface;
use Override;
use Phil\BookingBundle\Domain\Model\SessionPackage;
use Phil\BookingBundle\Domain\Repository\SessionPackageRepository;

/**
 * The packages of sessions with Doctrine; `StoredValueSessionLedger` writes them, with their balance.
 */
final readonly class DoctrineSessionPackageRepository implements SessionPackageRepository
{
    public function __construct(
        private EntityManagerInterface $entityManager,
    ) {
    }

    #[Override]
    public function get(string $id): ?SessionPackage
    {
        return $this->entityManager->find(SessionPackage::class, $id);
    }

    #[Override]
    public function byReference(string $reference): ?SessionPackage
    {
        return $this->entityManager->getRepository(SessionPackage::class)->findOneBy(['reference' => $reference]);
    }

    #[Override]
    public function of(string $holder): array
    {
        // A version 7 UUID sorts by the moment it was made.
        return $this->entityManager->getRepository(SessionPackage::class)->findBy(['holder' => $holder], ['id' => 'ASC']);
    }
}
