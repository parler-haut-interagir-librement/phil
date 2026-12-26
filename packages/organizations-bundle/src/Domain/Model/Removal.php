<?php

declare(strict_types=1);

namespace Phil\OrganizationsBundle\Domain\Model;

use DateTimeImmutable;
use Phil\OrganizationsBundle\Domain\ValueObject\MemberId;
use Phil\OrganizationsBundle\Domain\ValueObject\Moment;
use Phil\OrganizationsBundle\Domain\ValueObject\OrganizationId;

/**
 * The trace of a member someone removed from an organization: until a member who manages members lifts it, they do not
 * come back on their own, by an invitation made before it or by the verified domain.
 */
final class Removal
{
    private function __construct(
        public OrganizationId $organizationId,
        public MemberId $memberId,
        public DateTimeImmutable $removedAt,
    ) {
    }

    public static function of(OrganizationId $organizationId, MemberId $memberId, DateTimeImmutable $now): self
    {
        return new self($organizationId, $memberId, Moment::of($now));
    }

    /**
     * Whether the invitation was made after the removal. Moments are kept to the second: one made in the same second is
     * taken for an earlier one.
     */
    public function precedes(Invitation $invitation): bool
    {
        return $invitation->createdAt->getTimestamp() > $this->removedAt->getTimestamp();
    }
}
