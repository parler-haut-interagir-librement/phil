<?php

declare(strict_types=1);

namespace Phil\BookingBundle\Domain\Model;

use DateTimeImmutable;
use Doctrine\ORM\Mapping as ORM;
use Phil\BookingBundle\Domain\Exception\InvalidDefinition;
use Phil\BookingBundle\Domain\ProposalStatus;
use Symfony\Component\Uid\Uuid;

/**
 * Several times proposed to one person, who books one of them by a signed link before it expires. The times are not
 * held: one that was taken meanwhile is no longer offered. Its dates are not `readonly`: Doctrine reads the row again
 * after each claim, and refuses to set such a property to another object.
 */
#[ORM\Entity]
#[ORM\Table(name: self::TABLE)]
#[ORM\Index(name: 'phil_booking_proposal_expiry', columns: ['expires_at'])]
final class TimeProposal
{
    public const string TABLE = 'phil_booking_proposal';

    public const int MAX_STARTS = 20;

    #[ORM\Column(name: 'status', length: 16, enumType: ProposalStatus::class)]
    private ProposalStatus $status = ProposalStatus::Open;

    #[ORM\Column(name: 'reservation', length: 36, nullable: true, options: ['fixed' => true])]
    private ?string $reservation = null;

    /**
     * @param non-empty-list<int> $starts
     */
    private function __construct(
        #[ORM\Id]
        #[ORM\Column(name: 'id', length: 36, options: ['fixed' => true])]
        public readonly string $id,
        #[ORM\Column(name: 'type', length: 64)]
        public readonly string $type,
        #[ORM\Column(name: 'minutes')]
        public readonly int $minutes,
        /** @var non-empty-list<int> the starts, as Unix timestamps, in order */
        #[ORM\Column(name: 'starts', type: 'json')]
        public readonly array $starts,
        #[ORM\Column(name: 'expires_at', type: 'datetime_utc_immutable')]
        public private(set) DateTimeImmutable $expiresAt,
        #[ORM\Column(name: 'created_at', type: 'datetime_utc_immutable')]
        public private(set) DateTimeImmutable $createdAt,
    ) {
    }

    /**
     * @param list<DateTimeImmutable> $starts
     *
     * @throws InvalidDefinition when there are no times or too many, one is past, or the expiry is
     */
    public static function create(string $type, int $minutes, array $starts, DateTimeImmutable $expiresAt, DateTimeImmutable $now): self
    {
        $moments = array_unique(array_map(static fn (DateTimeImmutable $start): int => $start->getTimestamp(), $starts));
        sort($moments);

        if ([] === $moments || \count($moments) > self::MAX_STARTS) {
            throw InvalidDefinition::because(\sprintf('A proposal has from 1 to %d times.', self::MAX_STARTS));
        }

        if ($moments[0] <= $now->getTimestamp() || $expiresAt <= $now) {
            throw InvalidDefinition::because('The times proposed and the expiry of a proposal are still to come.');
        }

        return new self(Uuid::v7()->toRfc4122(), $type, $minutes, $moments, $expiresAt, $now);
    }

    public function status(): ProposalStatus
    {
        return $this->status;
    }

    /**
     * The appointment booked from it.
     */
    public function reservation(): ?string
    {
        return $this->reservation;
    }

    public function isOpen(DateTimeImmutable $now): bool
    {
        return ProposalStatus::Open === $this->status && $now < $this->expiresAt;
    }

    public function proposes(DateTimeImmutable $start): bool
    {
        return \in_array($start->getTimestamp(), $this->starts, true);
    }

    public function acceptedBy(string $reservation): void
    {
        $this->status = ProposalStatus::Accepted;
        $this->reservation = $reservation;
    }

    public function withdraw(): void
    {
        if (ProposalStatus::Open === $this->status) {
            $this->status = ProposalStatus::Withdrawn;
        }
    }
}
