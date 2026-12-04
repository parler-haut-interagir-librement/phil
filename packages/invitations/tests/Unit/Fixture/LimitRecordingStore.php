<?php

declare(strict_types=1);

namespace Phil\Invitations\Tests\Unit\Fixture;

use DateTimeImmutable;
use Override;
use Phil\Invitations\Acceptance;
use Phil\Invitations\AcceptOutcome;
use Phil\Invitations\Contract\InvitationStoreInterface;
use Phil\Invitations\InMemoryInvitationStore;
use Phil\Invitations\Invitation;

/**
 * The in-memory store, recording the limits the lists are asked with.
 */
final class LimitRecordingStore implements InvitationStoreInterface
{
    /**
     * @var list<int>
     */
    public array $limits = [];

    private readonly InMemoryInvitationStore $inner;

    public function __construct()
    {
        $this->inner = new InMemoryInvitationStore();
    }

    #[Override]
    public function add(Invitation $invitation, string $linkHash): void
    {
        $this->inner->add($invitation, $linkHash);
    }

    #[Override]
    public function get(string $invitationId): ?Invitation
    {
        return $this->inner->get($invitationId);
    }

    #[Override]
    public function findByLink(array $linkHashes): ?Invitation
    {
        return $this->inner->findByLink($linkHashes);
    }

    #[Override]
    public function findByAddress(string $scope, array $addressHashes, int $limit): array
    {
        $this->limits[] = $limit;

        return $this->inner->findByAddress($scope, $addressHashes, $limit);
    }

    #[Override]
    public function accept(string $invitationId, string $member, DateTimeImmutable $now): AcceptOutcome
    {
        return $this->inner->accept($invitationId, $member, $now);
    }

    #[Override]
    public function acceptanceOf(string $invitationId, string $member): ?Acceptance
    {
        return $this->inner->acceptanceOf($invitationId, $member);
    }

    #[Override]
    public function decline(string $invitationId, DateTimeImmutable $now): bool
    {
        return $this->inner->decline($invitationId, $now);
    }

    #[Override]
    public function revoke(string $invitationId, DateTimeImmutable $now): bool
    {
        return $this->inner->revoke($invitationId, $now);
    }

    #[Override]
    public function replaceLink(string $invitationId, string $linkHash, DateTimeImmutable $expiresAt, int $maxResends): bool
    {
        return $this->inner->replaceLink($invitationId, $linkHash, $expiresAt, $maxResends);
    }

    #[Override]
    public function countPending(string $inviter, DateTimeImmutable $now): int
    {
        return $this->inner->countPending($inviter, $now);
    }

    #[Override]
    public function countCreatedSince(string $inviter, DateTimeImmutable $since): int
    {
        return $this->inner->countCreatedSince($inviter, $since);
    }

    #[Override]
    public function sentBy(string $inviter, int $limit): array
    {
        $this->limits[] = $limit;

        return $this->inner->sentBy($inviter, $limit);
    }

    #[Override]
    public function acceptances(string $invitationId, int $limit): array
    {
        $this->limits[] = $limit;

        return $this->inner->acceptances($invitationId, $limit);
    }

    #[Override]
    public function purge(DateTimeImmutable $before): int
    {
        return $this->inner->purge($before);
    }
}
