<?php

declare(strict_types=1);

namespace Phil\ReservationBundle\Infrastructure\Privacy;

use DateTimeInterface;
use Override;
use Phil\PrivacyBundle\Application\Contract\PersonalDataEraser;
use Phil\PrivacyBundle\Application\Contract\PersonalDataExporter;
use Phil\PrivacyBundle\Domain\Retention\ErasureEffect;
use Phil\PrivacyBundle\Domain\Subject\DataSubject;
use Phil\PrivacyBundle\Domain\Subject\ErasureReport;
use Phil\PrivacyBundle\Domain\Subject\ModuleName;
use Phil\ReservationBundle\Domain\Contract\HolderReservations;
use Phil\ReservationBundle\Domain\Event\HolderErasing;
use Phil\ReservationBundle\Domain\Model\Reservation;
use Psr\EventDispatcher\EventDispatcherInterface;

/**
 * The reservations' part of an access or erasure request, the data subject being their holder: the export gives each
 * one with its resource; the erasure takes the holder off all of them, after a `HolderErasing`. The reservations stay as
 * they are, and keep their units: whether a booking to come is cancelled is the application's decision. Run twice, it
 * reports the same.
 */
final readonly class ReservationPrivacy implements PersonalDataExporter, PersonalDataEraser
{
    public const string MODULE = 'reservations';

    public function __construct(
        private HolderReservations $reservations,
        private ?EventDispatcherInterface $events = null,
    ) {
    }

    #[Override]
    public function module(): ModuleName
    {
        return ModuleName::fromString(self::MODULE);
    }

    #[Override]
    public function export(DataSubject $subject): array
    {
        $reservations = array_map(static fn (Reservation $reservation): array => [
            'id' => $reservation->id,
            'resource' => $reservation->resource()->name(),
            'starts_at' => $reservation->interval()->start->format(DateTimeInterface::ATOM),
            'ends_at' => $reservation->interval()->end->format(DateTimeInterface::ATOM),
            'quantity' => $reservation->quantity(),
            'status' => $reservation->status()->value,
            'created_at' => $reservation->createdAt()->format(DateTimeInterface::ATOM),
            'hold_expires_at' => $reservation->holdExpiresAt()?->format(DateTimeInterface::ATOM),
        ], $this->reservations->ofHolder($subject->value));

        return [] === $reservations ? [] : ['reservations' => $reservations];
    }

    #[Override]
    public function erase(DataSubject $subject): ErasureReport
    {
        $reservations = $this->reservations->ofHolder($subject->value);

        if ([] !== $reservations) {
            $this->events?->dispatch(new HolderErasing(array_map(static fn (Reservation $reservation): string => $reservation->id, $reservations)));

            foreach ($reservations as $reservation) {
                $reservation->forgetHolder();
            }

            $this->reservations->saveAll($reservations);
        }

        return ErasureReport::of(self::MODULE, [Reservation::TABLE => ErasureEffect::Redacted]);
    }
}
