<?php

declare(strict_types=1);

namespace Phil\DelegatedAccounts\Contract;

use DateTimeImmutable;
use Phil\DelegatedAccounts\Delegation;

/**
 * Where the delegations are kept, ended and revoked ones included: they are the history of who acted for whom.
 * Identifiers compare byte by byte, whatever the collation of the database: `Ab12` and `aB12` are two accounts.
 */
interface DelegationStore
{
    public function get(string $id): ?Delegation;

    /**
     * Saves a new delegation, or replaces the one with the same id.
     */
    public function save(Delegation $delegation): void;

    /**
     * @return list<Delegation> every delegation the account was given, in any state
     */
    public function ofActor(string $actorId): array;

    /**
     * @return list<Delegation> every delegation given over the account, in any state
     */
    public function ofSubject(string $subjectId): array;

    /**
     * The delegations whose end or revocation falls in `[$from, $until)`; a store may return more, never fewer.
     *
     * @return list<Delegation>
     */
    public function endingBetween(DateTimeImmutable $from, DateTimeImmutable $until): array;
}
