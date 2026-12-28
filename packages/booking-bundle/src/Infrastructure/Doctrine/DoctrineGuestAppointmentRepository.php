<?php

declare(strict_types=1);

namespace Phil\BookingBundle\Infrastructure\Doctrine;

use DateTimeImmutable;
use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\EntityManagerInterface;
use Override;
use Phil\BookingBundle\Domain\Model\GuestAppointment;
use Phil\BookingBundle\Domain\Repository\GuestAppointmentRepository;
use Phil\ReservationBundle\Domain\Model\Reservation;

/**
 * The appointments of the page with Doctrine.
 */
final readonly class DoctrineGuestAppointmentRepository implements GuestAppointmentRepository
{
    public function __construct(
        private EntityManagerInterface $entityManager,
    ) {
    }

    #[Override]
    public function get(string $reservation): ?GuestAppointment
    {
        return $this->entityManager->find(GuestAppointment::class, $reservation);
    }

    #[Override]
    public function save(GuestAppointment $appointment): void
    {
        $this->entityManager->persist($appointment);
        $this->entityManager->flush();
    }

    #[Override]
    public function about(string $subject): array
    {
        // The holder is kept by the reservation alone, whose collation ignores final spaces at least: it is compared again here.
        /** @var list<array{appointment: GuestAppointment, holder: ?string}> $rows */
        $rows = $this->entityManager
            ->createQuery('SELECT a AS appointment, r.holder AS holder FROM '.GuestAppointment::class.' a LEFT JOIN '.Reservation::class.' r WITH r.id = a.reservation WHERE r.holder = :subject OR (r.holder IS NULL AND LOWER(a.email) = :email) ORDER BY a.bookedAt ASC, a.reservation ASC')
            ->setParameter('subject', $subject)
            ->setParameter('email', mb_strtolower(trim($subject)))
            ->getResult();

        return array_column(array_filter($rows, static fn (array $row): bool => \in_array($row['holder'], [null, $subject], true)), 'appointment');
    }

    #[Override]
    public function remove(GuestAppointment ...$appointments): void
    {
        $this->entityManager->getConnection()->executeStatement(
            'DELETE FROM '.GuestAppointment::TABLE.' WHERE reservation IN (?)',
            [array_map(static fn (GuestAppointment $appointment): string => $appointment->reservation, $appointments)],
            [ArrayParameterType::STRING],
        );

        foreach ($appointments as $appointment) {
            $this->entityManager->detach($appointment);
        }
    }

    #[Override]
    public function purge(DateTimeImmutable $before): int
    {
        return (int) $this->entityManager->getConnection()->executeStatement('DELETE FROM '.GuestAppointment::TABLE.' WHERE ends_at < ?', [$before], [Types::DATETIME_UTC_IMMUTABLE]);
    }
}
