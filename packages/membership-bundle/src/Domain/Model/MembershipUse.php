<?php

declare(strict_types=1);

namespace Phil\MembershipBundle\Domain\Model;

use DateTimeImmutable;
use Doctrine\ORM\Mapping as ORM;

/**
 * One use a membership served: a ticket, a booking, an order line, named by the application. Its time span, when it
 * has one, is what a level without parallel use keeps from overlapping.
 */
#[ORM\Entity]
#[ORM\Table(name: 'phil_membership_use')]
final class MembershipUse
{
    /** Not stored: a use released is removed from the store when the application flushes. */
    private bool $released = false;

    public function __construct(
        #[ORM\Id]
        #[ORM\Column(name: 'membership_id', length: 36)]
        public readonly string $membershipId,
        #[ORM\Id]
        #[ORM\Column(name: 'usage_ref', length: 255)]
        public readonly string $usage,
        #[ORM\Column(name: 'beneficiary', length: 255)]
        public readonly string $beneficiary,
        #[ORM\Column(name: 'used_at', type: 'datetime_utc_immutable')]
        public readonly DateTimeImmutable $usedAt,
        #[ORM\Column(name: 'valid_from', type: 'datetime_utc_immutable', nullable: true)]
        public readonly ?DateTimeImmutable $validFrom = null,
        #[ORM\Column(name: 'valid_until', type: 'datetime_utc_immutable', nullable: true)]
        public readonly ?DateTimeImmutable $validUntil = null,
    ) {
    }

    /**
     * Gives the use back; false when it already was, in the time before its removal is written.
     */
    public function release(): bool
    {
        if ($this->released) {
            return false;
        }

        return $this->released = true;
    }

    /**
     * Whether this use's span and `[$from, $until)` share an instant; a use without a span overlaps nothing.
     */
    public function overlaps(DateTimeImmutable $from, DateTimeImmutable $until): bool
    {
        return $this->validFrom instanceof DateTimeImmutable && $this->validUntil instanceof DateTimeImmutable && $this->validFrom < $until && $from < $this->validUntil;
    }
}
