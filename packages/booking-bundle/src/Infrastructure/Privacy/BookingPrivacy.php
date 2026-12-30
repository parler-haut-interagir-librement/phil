<?php

declare(strict_types=1);

namespace Phil\BookingBundle\Infrastructure\Privacy;

use DateTimeInterface;
use Override;
use Phil\BookingBundle\Application\SessionPackages;
use Phil\BookingBundle\Domain\Model\GuestAppointment;
use Phil\BookingBundle\Domain\Model\SessionPackage;
use Phil\BookingBundle\Domain\Repository\GuestAppointmentRepository;
use Phil\PrivacyBundle\Application\Contract\PersonalDataEraser;
use Phil\PrivacyBundle\Application\Contract\PersonalDataExporter;
use Phil\PrivacyBundle\Domain\Retention\ErasureEffect;
use Phil\PrivacyBundle\Domain\Subject\DataSubject;
use Phil\PrivacyBundle\Domain\Subject\ErasureReport;
use Phil\PrivacyBundle\Domain\Subject\ModuleName;

/**
 * The bundle's part of an access or erasure request: the appointments and the packages of an identifier, or, when the
 * subject is an address, the appointments booked under it by someone not signed in. Erasing deletes the appointments'
 * names, addresses and notes with their rows; their reservations stay, with no address, and the
 * identifier that holds them until `phil/reservation-bundle` erases it. The packages are kept, as what is owed.
 */
final readonly class BookingPrivacy implements PersonalDataExporter, PersonalDataEraser
{
    public const string MODULE = 'booking';

    public function __construct(
        private GuestAppointmentRepository $guests,
        private ?SessionPackages $packages = null,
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
        return array_filter([
            'appointments' => array_map($this->appointment(...), $this->guests->about($subject->value)),
            'packages' => $this->packages instanceof SessionPackages ? $this->packages($this->packages, $subject->value) : [],
        ], static fn (array $records): bool => [] !== $records);
    }

    #[Override]
    public function erase(DataSubject $subject): ErasureReport
    {
        $this->guests->remove(...$this->guests->about($subject->value));
        $effects = [GuestAppointment::TABLE => ErasureEffect::Deleted];

        if ($this->packages instanceof SessionPackages) {
            $effects[SessionPackage::TABLE] = ErasureEffect::Survives;
        }

        return ErasureReport::of(self::MODULE, $effects);
    }

    /**
     * @return array<string, mixed>
     */
    private function appointment(GuestAppointment $appointment): array
    {
        return [
            'reservation' => $appointment->reservation,
            'type' => $appointment->type,
            'name' => $appointment->name,
            'email' => $appointment->email,
            'note' => $appointment->note,
            'locale' => $appointment->locale,
            'booked_at' => $appointment->bookedAt->format(DateTimeInterface::ATOM),
            'ends_at' => $appointment->endsAt()->format(DateTimeInterface::ATOM),
            'deposit' => $appointment->deposit()?->toDecimal(),
            'deposit_state' => $appointment->depositState()?->value,
            'cancellation_reason' => $appointment->cancellationReason()?->value,
        ];
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function packages(SessionPackages $packages, string $holder): array
    {
        return array_map(static fn (SessionPackage $package): array => [
            'id' => $package->id,
            'types' => $package->types,
            'sessions' => $package->sessions,
            'left' => $packages->left($package),
            'session_value' => $package->sessionValue()->toDecimal(),
            'currency' => $package->sessionValue()->currency->code,
            'bought_at' => $package->boughtAt->format(DateTimeInterface::ATOM),
            'expires_at' => $package->expiresAt?->format(DateTimeInterface::ATOM),
        ], $packages->of($holder));
    }
}
