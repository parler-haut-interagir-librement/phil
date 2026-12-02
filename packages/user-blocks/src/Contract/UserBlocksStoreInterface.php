<?php

declare(strict_types=1);

namespace Phil\UserBlocks\Contract;

use DateTimeImmutable;
use Phil\UserBlocks\KeywordFilter;
use Phil\UserBlocks\Restriction;
use Phil\UserBlocks\Target;

/**
 * Where the members' restrictions and keyword filters are kept. A member holds one restriction per target at most.
 *
 * The store gives back what it holds, expired or not: the library reads the moment a measure ends, and
 * `purgeExpired()` removes the ones that ended.
 */
interface UserBlocksStoreInterface
{
    public function find(string $owner, Target $target): ?Restriction;

    /**
     * Records a restriction; one the owner holds on the same target is replaced.
     */
    public function save(Restriction $restriction): void;

    public function remove(string $owner, Target $target): void;

    /**
     * The member's restrictions, in the order they were saved.
     *
     * @return list<Restriction>
     */
    public function restrictionsOf(string $owner): array;

    public function countRestrictionsOf(string $owner): int;

    /**
     * The restrictions each of two members holds on the other.
     *
     * @return list<Restriction>
     */
    public function between(string $member, string $other): array;

    /**
     * The restrictions these members hold on these targets: who among the recipients of a notification mutes its
     * author, its group or one of its domains.
     *
     * @param list<Target> $targets
     * @param list<string> $owners
     *
     * @return list<Restriction>
     */
    public function restrictionsOn(array $targets, array $owners): array;

    public function findFilter(string $owner, string $id): ?KeywordFilter;

    /**
     * Records a keyword filter; one with the same owner and identifier is replaced.
     */
    public function saveFilter(KeywordFilter $filter): void;

    public function removeFilter(string $owner, string $id): void;

    /**
     * The member's keyword filters, in the order they were first saved.
     *
     * @return list<KeywordFilter>
     */
    public function filtersOf(string $owner): array;

    /**
     * The keyword filters of these members.
     *
     * @param list<string> $owners
     *
     * @return list<KeywordFilter>
     */
    public function filtersFor(array $owners): array;

    /**
     * Removes every restriction the member holds and every one held on them as a member, and their keyword filters.
     */
    public function forget(string $member): void;

    /**
     * Removes the restrictions and keyword filters that ended at that moment or before.
     *
     * @return int how many were removed
     */
    public function purgeExpired(DateTimeImmutable $now): int;
}
