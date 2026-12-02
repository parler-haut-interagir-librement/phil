<?php

declare(strict_types=1);

namespace Phil\Reputation\Contract;

use Phil\Reputation\Entry;

/**
 * Where the ledger is kept. The reputation is never stored: it is read from the entries, so that a recognition
 * withdrawn takes back exactly what it gave.
 */
interface ReputationStoreInterface
{
    public function find(string $id): ?Entry;

    /**
     * Records an entry. One with the same identifier is replaced where it stands: an annulled recognition keeps its place
     * in the ledger.
     */
    public function add(Entry $entry): void;

    public function remove(string $id): void;

    /**
     * The member's entries, of every type, in the order they were first recorded: by their moment, then as they came.
     *
     * @return list<Entry>
     */
    public function entriesOf(string $member): array;

    /**
     * The recognitions one peer gave a member on a day, annulled or not.
     *
     * @return list<Entry>
     */
    public function recognitionsBetween(string $by, string $member, string $day): array;

    /**
     * The members whom a peer recognized or marked as not helpful.
     *
     * @return list<string>
     */
    public function membersRecognizedBy(string $by): array;

    /**
     * Removes every recognition and "not helpful" a peer gave; corrections stay.
     */
    public function forgetBy(string $by): void;

    /**
     * Removes every entry of the member.
     */
    public function forgetMember(string $member): void;
}
