<?php

declare(strict_types=1);

namespace Phil\BookingBundle\Infrastructure\Doctrine;

use Doctrine\ORM\EntityManagerInterface;
use Override;
use Phil\BookingBundle\Domain\Model\SessionPackage;
use Phil\BookingBundle\Domain\Repository\SessionPackageRepository;

/**
 * The packages of sessions with Doctrine; `StoredValueSessionLedger` writes them, with their balance. A holder and a
 * reference are compared with their length too: `utf8mb4_bin` ignores final spaces, which PHP does not.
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
        $package = $this->entityManager->getRepository(SessionPackage::class)->findOneBy(['reference' => $reference]);

        return $package?->reference === $reference ? $package : null;
    }

    #[Override]
    public function of(string $holder): array
    {
        // A version 7 UUID sorts by the moment it was made.
        /** @var list<SessionPackage> */
        return $this->entityManager->createQueryBuilder()
            ->select('p')
            ->from(SessionPackage::class, 'p')
            ->where('p.holder = :holder AND LENGTH(p.holder) = LENGTH(:holder)')
            ->setParameter('holder', $holder)
            ->orderBy('p.id', 'ASC')
            ->getQuery()
            ->getResult();
    }
}
