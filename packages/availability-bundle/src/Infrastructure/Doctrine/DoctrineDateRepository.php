<?php

declare(strict_types=1);

namespace Phil\AvailabilityBundle\Infrastructure\Doctrine;

use DateTimeImmutable;
use Doctrine\ORM\EntityManagerInterface;
use Override;
use Phil\Availability\DateException;
use Phil\AvailabilityBundle\Domain\Model\StoredDate;
use Phil\AvailabilityBundle\Domain\Repository\DateRepository;

/**
 * The days with hours of their own with Doctrine.
 */
final readonly class DoctrineDateRepository implements DateRepository
{
    private const string BETWEEN = ' FROM '.StoredDate::class.' d WHERE d.resource = :resource AND d.day >= :first AND d.day <= :last ORDER BY d.day ASC';

    public function __construct(
        private EntityManagerInterface $entityManager,
    ) {
    }

    #[Override]
    public function between(string $resource, string $first, string $last): array
    {
        /** @var list<StoredDate> */
        return $this->entityManager->createQuery('SELECT d'.self::BETWEEN)
            ->setParameter('resource', $resource)
            ->setParameter('first', $first)
            ->setParameter('last', $last)
            ->getResult();
    }

    #[Override]
    public function exceptions(string $resource, string $first, string $last): array
    {
        /** @var list<array{day: DateTimeImmutable, hours: list<array{int, int}>}> $rows */
        $rows = $this->entityManager->createQuery('SELECT d.day, d.hours'.self::BETWEEN)
            ->setParameter('resource', $resource)
            ->setParameter('first', $first)
            ->setParameter('last', $last)
            ->getArrayResult();

        return array_map(static fn (array $row): DateException => new DateException($row['day']->format('Y-m-d'), $row['hours']), $rows);
    }

    #[Override]
    public function save(StoredDate ...$dates): void
    {
        foreach ($dates as $date) {
            $this->entityManager->persist($date);
        }

        $this->entityManager->flush();
    }

    #[Override]
    public function remove(string $resource, string $day): bool
    {
        return $this->entityManager->createQuery('DELETE FROM '.StoredDate::class.' d WHERE d.resource = :resource AND d.day = :day')
            ->setParameter('resource', $resource)
            ->setParameter('day', $day)
            ->execute() > 0;
    }

    #[Override]
    public function purge(string $before): int
    {
        /** @var int */
        return $this->entityManager->createQuery('DELETE FROM '.StoredDate::class.' d WHERE d.day < :before')
            ->setParameter('before', $before)
            ->execute();
    }
}
