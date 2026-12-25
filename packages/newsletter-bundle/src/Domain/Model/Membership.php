<?php

declare(strict_types=1);

namespace Phil\NewsletterBundle\Domain\Model;

use DateTimeImmutable;
use Phil\NewsletterBundle\Domain\Enum\MembershipStatus;

/**
 * A subscriber's place on one list.
 */
final class Membership
{
    /**
     * @param DateTimeImmutable|null $confirmationSentAt when the confirmation of a double opt-in left; subscribing again
     *                                                   starts a new membership without it
     * @param string|null            $pendingExternalId  the external id asked with an address nobody verified: the subscriber takes
     *                                                   it once the confirmation shows that the address is theirs
     */
    public function __construct(
        public readonly string $subscriberId,
        public readonly string $listId,
        public private(set) MembershipStatus $status,
        public private(set) DateTimeImmutable $changedAt,
        public readonly ?DateTimeImmutable $confirmationSentAt = null,
        public private(set) ?string $pendingExternalId = null,
    ) {
    }

    public function activate(DateTimeImmutable $now): void
    {
        $this->status = MembershipStatus::Active;
        $this->changedAt = $now;
        $this->pendingExternalId = null;
    }

    public function leave(DateTimeImmutable $now): void
    {
        $this->status = MembershipStatus::Unsubscribed;
        $this->changedAt = $now;
        $this->pendingExternalId = null;
    }

    /**
     * The subscription goes no further: the confirmation was not sent, since the domain of the address receives no
     * mail. Subscribing again starts a new confirmation.
     */
    public function refuse(DateTimeImmutable $now): void
    {
        $this->status = MembershipStatus::Refused;
        $this->changedAt = $now;
        $this->pendingExternalId = null;
    }

    public function isActive(): bool
    {
        return MembershipStatus::Active === $this->status;
    }
}
