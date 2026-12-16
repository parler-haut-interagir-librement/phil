<?php

declare(strict_types=1);

namespace Phil\Invitations\Contract;

use DateTimeImmutable;
use Phil\Invitations\Acceptance;
use Phil\Invitations\AcceptOutcome;
use Phil\Invitations\Invitation;

/**
 * Where the invitations live. Each change is one atomic step of the store, conditioned on the state it changes, so
 * that two requests never both use the last place of a link, nor accept, decline and revoke the same invitation at once.
 *
 * Identifiers and hashes compare byte by byte; moments are whole seconds.
 */
interface InvitationStoreInterface
{
    /**
     * Adds an invitation and the keyed hash of its link.
     */
    public function add(Invitation $invitation, string $linkHash): void;

    public function get(string $invitationId): ?Invitation;

    /**
     * The invitation whose link has one of these hashes — one per key of the hasher —, or null.
     *
     * @param non-empty-list<string> $linkHashes
     */
    public function findByLink(array $linkHashes): ?Invitation;

    /**
     * The personal invitations to a scope whose address has one of these hashes, newest first, at most `$limit`.
     *
     * @param non-empty-list<string> $addressHashes
     * @param positive-int           $limit
     *
     * @return list<Invitation>
     */
    public function findByAddress(string $scope, array $addressHashes, int $limit): array;

    /**
     * Records a use by this member, where the invitation still has one of these link hashes, is neither revoked nor
     * declined, has not expired at `$now`, and has a use left; a member already recorded is found, not counted again,
     * and only while the link is still current: a link replaced in between confirms nothing.
     *
     * @param non-empty-list<string> $linkHashes the hashes the link was found by
     */
    public function accept(string $invitationId, array $linkHashes, string $member, DateTimeImmutable $now): AcceptOutcome;

    /**
     * The acceptance of this member, or null.
     */
    public function acceptanceOf(string $invitationId, string $member): ?Acceptance;

    /**
     * Declines a personal invitation that still has one of these link hashes and is still pending at `$now`.
     *
     * @param non-empty-list<string> $linkHashes the hashes the link was found by
     */
    public function decline(string $invitationId, array $linkHashes, DateTimeImmutable $now): bool;

    /**
     * Revokes an invitation not yet revoked.
     */
    public function revoke(string $invitationId, DateTimeImmutable $now): bool;

    /**
     * Replaces the link of an invitation neither revoked nor declined, with a use left, sent again fewer than
     * `$maxResends` times, and moves its expiry: the former link no longer opens.
     */
    public function replaceLink(string $invitationId, string $linkHash, DateTimeImmutable $expiresAt, int $maxResends): bool;

    /**
     * How many invitations of this inviter are still pending at `$now`.
     */
    public function countPending(string $inviter, DateTimeImmutable $now): int;

    /**
     * How many invitations this inviter created after `$since`.
     */
    public function countCreatedSince(string $inviter, DateTimeImmutable $since): int;

    /**
     * The invitations of this inviter, newest first, at most `$limit`.
     *
     * @param positive-int $limit
     *
     * @return list<Invitation>
     */
    public function sentBy(string $inviter, int $limit): array;

    /**
     * The people who accepted an invitation, in the order they did — by member at the same second —, at most `$limit`.
     *
     * @param positive-int $limit
     *
     * @return list<Acceptance>
     */
    public function acceptances(string $invitationId, int $limit): array;

    /**
     * Deletes the invitations, and their acceptances, revoked, declined or expired before `$before`; returns how many.
     */
    public function purge(DateTimeImmutable $before): int;
}
