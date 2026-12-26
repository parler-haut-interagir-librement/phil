<?php

declare(strict_types=1);

namespace Phil\BookingBundle\Domain\Model;

use DateTimeImmutable;
use Doctrine\ORM\Mapping as ORM;
use Phil\BookingBundle\Domain\CancellationReason;
use Phil\BookingBundle\Domain\DepositState;
use Phil\BookingBundle\Domain\ValueObject\GuestDetails;
use Phil\Money\Currency;
use Phil\Money\Money;

/**
 * What the bundle keeps beside a reservation booked on the page: who came, the answers' entry, the link and the
 * package it used, its deposit, and why it was cancelled. The reservation keeps the time, the units and the status.
 *
 * It holds a name and an address: `phil:booking:purge` deletes it once its retention is over.
 */
#[ORM\Entity]
#[ORM\Table(name: self::TABLE)]
#[ORM\Index(name: 'phil_booking_appointment_end', columns: ['ends_at'])]
#[ORM\Index(name: 'phil_booking_appointment_email', columns: ['email'])]
final class GuestAppointment
{
    public const string TABLE = 'phil_booking_appointment';

    #[ORM\Column(name: 'entry', length: 36, nullable: true)]
    private ?string $entry = null;

    #[ORM\Column(name: 'link', length: 36, nullable: true, options: ['fixed' => true])]
    private ?string $link = null;

    #[ORM\Column(name: 'package', length: 36, nullable: true, options: ['fixed' => true])]
    private ?string $package = null;

    #[ORM\Column(name: 'deposit', type: 'bigint', nullable: true)]
    private ?int $depositMinorUnits = null;

    #[ORM\Column(name: 'deposit_currency', length: 3, nullable: true, options: ['fixed' => true])]
    private ?string $depositCurrency = null;

    #[ORM\Column(name: 'deposit_state', length: 16, nullable: true, enumType: DepositState::class)]
    private ?DepositState $depositState = null;

    #[ORM\Column(name: 'cancellation_reason', length: 32, nullable: true, enumType: CancellationReason::class)]
    private ?CancellationReason $cancellationReason = null;

    #[ORM\Version]
    #[ORM\Column(name: 'version', type: 'integer')]
    private int $version = 1;

    private function __construct(
        #[ORM\Id]
        #[ORM\Column(name: 'reservation', length: 36, options: ['fixed' => true])]
        public readonly string $reservation,
        #[ORM\Column(name: 'type', length: 64)]
        public readonly string $type,
        #[ORM\Column(name: 'name', length: GuestDetails::NAME_LENGTH)]
        public readonly string $name,
        #[ORM\Column(name: 'email', length: GuestDetails::EMAIL_LENGTH)]
        public readonly string $email,
        #[ORM\Column(name: 'note', length: GuestDetails::NOTE_LENGTH, nullable: true)]
        public readonly ?string $note,
        #[ORM\Column(name: 'locale', length: 32)]
        public readonly string $locale,
        #[ORM\Column(name: 'ends_at', type: 'datetime_utc_immutable')]
        private DateTimeImmutable $endsAt,
        #[ORM\Column(name: 'booked_at', type: 'datetime_utc_immutable')]
        public readonly DateTimeImmutable $bookedAt,
    ) {
    }

    public static function of(string $reservation, string $type, GuestDetails $guest, DateTimeImmutable $endsAt, DateTimeImmutable $now): self
    {
        return new self($reservation, $type, $guest->name, $guest->email, $guest->note, $guest->locale, $endsAt, $now);
    }

    public function endsAt(): DateTimeImmutable
    {
        return $this->endsAt;
    }

    public function moveTo(DateTimeImmutable $endsAt): void
    {
        $this->endsAt = $endsAt;
    }

    /**
     * The identifier of its entry in `phil/forms-bundle`, which keeps the answers and their own retention.
     */
    public function entry(): ?string
    {
        return $this->entry;
    }

    public function answeredIn(?string $entry): void
    {
        $this->entry = $entry;
    }

    /**
     * The private link whose use it took, until that use is given back.
     */
    public function link(): ?string
    {
        return $this->link;
    }

    public function openedBy(?string $link): void
    {
        $this->link = $link;
    }

    /**
     * The package a session of which pays for it.
     */
    public function package(): ?string
    {
        return $this->package;
    }

    public function paidBy(?string $package): void
    {
        $this->package = $package;
    }

    public function deposit(): ?Money
    {
        return null === $this->depositMinorUnits || null === $this->depositCurrency ? null : Money::of($this->depositMinorUnits, Currency::of($this->depositCurrency));
    }

    public function depositState(): ?DepositState
    {
        return $this->depositState;
    }

    public function awaitDeposit(Money $deposit): void
    {
        $this->depositMinorUnits = $deposit->minorUnits;
        $this->depositCurrency = $deposit->currency->code;
        $this->depositState = DepositState::Awaited;
    }

    public function settleDeposit(DepositState $state): void
    {
        if ($this->depositState instanceof DepositState) {
            $this->depositState = $state;
        }
    }

    /**
     * Whether something already paid stands for the fees of the policy.
     */
    public function isPrepaid(): bool
    {
        return null !== $this->package || $this->depositState instanceof DepositState;
    }

    public function cancellationReason(): ?CancellationReason
    {
        return $this->cancellationReason;
    }

    public function cancelledFor(?CancellationReason $reason): void
    {
        $this->cancellationReason = $reason;
    }

    public function version(): int
    {
        return $this->version;
    }
}
