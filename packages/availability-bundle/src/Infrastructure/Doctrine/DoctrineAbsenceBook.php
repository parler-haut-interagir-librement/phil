<?php

declare(strict_types=1);

namespace Phil\AvailabilityBundle\Infrastructure\Doctrine;

use DateTimeImmutable;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\EntityManagerInterface;
use Override;
use Phil\Availability\Absence;
use Phil\Availability\AbsenceReason;
use Phil\Availability\Contract\AbsenceBook;
use Phil\AvailabilityBundle\Domain\Model\StoredAbsence;
use Phil\AvailabilityBundle\Domain\ValueObject\AbsenceId;
use Phil\Reservation\Interval;

/**
 * The absences the rules read, value by value and never from the entities already loaded: under the lock of a resource,
 * only what the database holds now counts. The private note stays there, since no rule needs it.
 */
final readonly class DoctrineAbsenceBook implements AbsenceBook
{
    public function __construct(
        private EntityManagerInterface $entityManager,
    ) {
    }

    #[Override]
    public function during(string $resourceId, Interval $interval): array
    {
        /** @var list<array{id: AbsenceId, startsAt: DateTimeImmutable, endsAt: DateTimeImmutable, reason: AbsenceReason, showsReason: bool, publicNote: ?string, forwardTo: ?string}> $rows */
        $rows = $this->entityManager->createQuery('SELECT a.id, a.startsAt, a.endsAt, a.reason, a.showsReason, a.publicNote, IDENTITY(a.forwardTo) AS forwardTo FROM '.StoredAbsence::class.' a WHERE a.resource = :resource AND a.startsAt < :until AND a.endsAt > :from ORDER BY a.startsAt ASC, a.id ASC')
            ->setParameter('resource', $resourceId)
            ->setParameter('from', $interval->start, Types::DATETIME_UTC_IMMUTABLE)
            ->setParameter('until', $interval->end, Types::DATETIME_UTC_IMMUTABLE)
            ->getArrayResult();

        return array_map(static fn (array $row): Absence => new Absence(
            $row['id']->toString(),
            $resourceId,
            new Interval($row['startsAt'], $row['endsAt']),
            $row['reason'],
            $row['showsReason'],
            $row['publicNote'],
            null,
            $row['forwardTo'],
        ), $rows);
    }
}
