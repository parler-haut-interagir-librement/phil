<?php

declare(strict_types=1);

namespace Phil\Invitations;

use DateTimeImmutable;
use LogicException;
use Override;
use Phil\Invitations\Contract\InvitationStoreInterface;

/**
 * The invitations in memory, for tests and scripts: the same contract as the database store, lost at the end of the
 * process. One process alone writes it, so each change is atomic by construction.
 */
final class InMemoryInvitationStore implements InvitationStoreInterface
{
    /**
     * @var array<string, Invitation>
     */
    private array $invitations = [];

    /**
     * @var array<string, string> invitation identifiers by link hash
     */
    private array $links = [];

    /**
     * @var array<string, list<Acceptance>>
     */
    private array $acceptances = [];

    #[Override]
    public function add(Invitation $invitation, string $linkHash): void
    {
        if (isset($this->invitations[$invitation->id]) || isset($this->links[$linkHash])) {
            throw new LogicException('An invitation or a link is added once.');
        }

        $this->invitations[$invitation->id] = $invitation;
        $this->links[$linkHash] = $invitation->id;
    }

    #[Override]
    public function get(string $invitationId): ?Invitation
    {
        return $this->invitations[$invitationId] ?? null;
    }

    #[Override]
    public function findByLink(array $linkHashes): ?Invitation
    {
        foreach ($linkHashes as $hash) {
            if (isset($this->links[$hash])) {
                return $this->invitations[$this->links[$hash]];
            }
        }

        return null;
    }

    #[Override]
    public function findByAddress(string $scope, array $addressHashes, int $limit): array
    {
        $found = array_filter(
            $this->invitations,
            static fn (Invitation $invitation): bool => $scope === $invitation->scope && \in_array($invitation->addressHash, $addressHashes, true),
        );

        return \array_slice($this->newestFirst($found), 0, $limit);
    }

    #[Override]
    public function accept(string $invitationId, array $linkHashes, string $member, DateTimeImmutable $now): AcceptOutcome
    {
        $invitation = $this->invitations[$invitationId] ?? null;

        if (!$invitation instanceof Invitation || !$this->holdsLink($invitationId, $linkHashes)) {
            return AcceptOutcome::Unavailable;
        }

        if ($this->acceptanceOf($invitationId, $member) instanceof Acceptance) {
            return AcceptOutcome::AlreadyAccepted;
        }

        if ($invitation->revokedAt instanceof DateTimeImmutable || $invitation->declinedAt instanceof DateTimeImmutable || $now >= $invitation->expiresAt || $invitation->uses >= $invitation->maxUses) {
            return AcceptOutcome::Unavailable;
        }

        $this->invitations[$invitationId] = $this->copy($invitation, uses: $invitation->uses + 1);
        $this->acceptances[$invitationId][] = new Acceptance($invitationId, $member, $now);

        return AcceptOutcome::Accepted;
    }

    #[Override]
    public function acceptanceOf(string $invitationId, string $member): ?Acceptance
    {
        foreach ($this->acceptances[$invitationId] ?? [] as $acceptance) {
            if ($member === $acceptance->member) {
                return $acceptance;
            }
        }

        return null;
    }

    #[Override]
    public function decline(string $invitationId, array $linkHashes, DateTimeImmutable $now): bool
    {
        $invitation = $this->invitations[$invitationId] ?? null;

        if (!$invitation instanceof Invitation || !$this->holdsLink($invitationId, $linkHashes) || InvitationKind::Personal !== $invitation->kind || InvitationStatus::Pending !== $invitation->statusAt($now)) {
            return false;
        }

        $this->invitations[$invitationId] = $this->copy($invitation, declinedAt: $now);

        return true;
    }

    #[Override]
    public function revoke(string $invitationId, DateTimeImmutable $now): bool
    {
        $invitation = $this->invitations[$invitationId] ?? null;

        if (!$invitation instanceof Invitation || $invitation->revokedAt instanceof DateTimeImmutable) {
            return false;
        }

        $this->invitations[$invitationId] = $this->copy($invitation, revokedAt: $now);

        return true;
    }

    #[Override]
    public function replaceLink(string $invitationId, string $linkHash, DateTimeImmutable $expiresAt, int $maxResends): bool
    {
        $invitation = $this->invitations[$invitationId] ?? null;

        if (!$invitation instanceof Invitation || $invitation->uses >= $invitation->maxUses || $invitation->revokedAt instanceof DateTimeImmutable || $invitation->declinedAt instanceof DateTimeImmutable || $invitation->resends >= $maxResends) {
            return false;
        }

        $this->links = array_filter($this->links, static fn (string $id): bool => $invitationId !== $id);
        $this->links[$linkHash] = $invitationId;
        $this->invitations[$invitationId] = $this->copy($invitation, resends: $invitation->resends + 1, expiresAt: $expiresAt);

        return true;
    }

    #[Override]
    public function countPending(string $inviter, DateTimeImmutable $now): int
    {
        return \count(array_filter(
            $this->invitations,
            static fn (Invitation $invitation): bool => $inviter === $invitation->inviter && InvitationStatus::Pending === $invitation->statusAt($now),
        ));
    }

    #[Override]
    public function countCreatedSince(string $inviter, DateTimeImmutable $since): int
    {
        return \count(array_filter(
            $this->invitations,
            static fn (Invitation $invitation): bool => $inviter === $invitation->inviter && $invitation->createdAt > $since,
        ));
    }

    #[Override]
    public function sentBy(string $inviter, int $limit): array
    {
        $sent = array_filter($this->invitations, static fn (Invitation $invitation): bool => $inviter === $invitation->inviter);

        return \array_slice($this->newestFirst($sent), 0, $limit);
    }

    #[Override]
    public function acceptances(string $invitationId, int $limit): array
    {
        $acceptances = $this->acceptances[$invitationId] ?? [];
        usort($acceptances, static fn (Acceptance $a, Acceptance $b): int => [$a->acceptedAt, $a->member] <=> [$b->acceptedAt, $b->member]);

        return \array_slice($acceptances, 0, $limit);
    }

    #[Override]
    public function purge(DateTimeImmutable $before): int
    {
        $purged = 0;

        foreach ($this->invitations as $id => $invitation) {
            if ($invitation->expiresAt < $before || ($invitation->revokedAt ?? $before) < $before || ($invitation->declinedAt ?? $before) < $before) {
                unset($this->invitations[$id], $this->acceptances[$id]);
                $this->links = array_filter($this->links, static fn (string $invitationId): bool => $id !== $invitationId);
                ++$purged;
            }
        }

        return $purged;
    }

    /**
     * @param list<string> $linkHashes
     */
    private function holdsLink(string $invitationId, array $linkHashes): bool
    {
        return array_any($linkHashes, fn (string $hash): bool => $invitationId === ($this->links[$hash] ?? null));
    }

    /**
     * @param array<string, Invitation> $invitations
     *
     * @return list<Invitation>
     */
    private function newestFirst(array $invitations): array
    {
        usort($invitations, static fn (Invitation $a, Invitation $b): int => [$b->createdAt, $b->id] <=> [$a->createdAt, $a->id]);

        return $invitations;
    }

    private function copy(
        Invitation $invitation,
        ?int $uses = null,
        ?int $resends = null,
        ?DateTimeImmutable $expiresAt = null,
        ?DateTimeImmutable $revokedAt = null,
        ?DateTimeImmutable $declinedAt = null,
    ): Invitation {
        return new Invitation(
            $invitation->id,
            $invitation->kind,
            $invitation->scope,
            $invitation->inviter,
            $invitation->grant,
            $invitation->createdAt,
            $expiresAt ?? $invitation->expiresAt,
            $invitation->addressHash,
            $invitation->maxUses,
            $invitation->allowedDomains,
            $uses ?? $invitation->uses,
            $resends ?? $invitation->resends,
            $revokedAt ?? $invitation->revokedAt,
            $declinedAt ?? $invitation->declinedAt,
        );
    }
}
