<?php

declare(strict_types=1);

namespace Phil\MembershipBundle\Domain\Model;

use DateTimeImmutable;
use Doctrine\ORM\Mapping as ORM;

/**
 * A member attached to someone else's membership — a family's, an organization's — who stands as the membership
 * stands.
 */
#[ORM\Entity]
#[ORM\Table(name: 'phil_membership_attached')]
#[ORM\Index(columns: ['member'])]
final class AttachedMember
{
    public function __construct(
        #[ORM\Id]
        #[ORM\Column(name: 'membership_id', length: 36)]
        public readonly string $membershipId,
        #[ORM\Id]
        #[ORM\Column(name: 'member', length: 255)]
        public readonly string $member,
        #[ORM\Column(name: 'attached_at', type: 'datetime_utc_immutable')]
        public readonly DateTimeImmutable $attachedAt,
    ) {
    }
}
