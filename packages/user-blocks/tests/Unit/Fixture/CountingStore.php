<?php

declare(strict_types=1);

namespace Phil\UserBlocks\Tests\Unit\Fixture;

use DateTimeImmutable;
use LogicException;
use Phil\UserBlocks\Contract\UserBlocksStoreInterface;
use Phil\UserBlocks\InMemoryUserBlocksStore;
use Phil\UserBlocks\KeywordFilter;
use Phil\UserBlocks\Restriction;
use Phil\UserBlocks\Target;

/**
 * The in-memory store, counting the reads of the notification checks and refusing the lists that are not lists.
 */
final class CountingStore implements UserBlocksStoreInterface
{
    public int $reads = 0;

    public function __construct(
        private readonly InMemoryUserBlocksStore $store = new InMemoryUserBlocksStore(),
    ) {
    }

    public function find(string $owner, Target $target): ?Restriction
    {
        return $this->store->find($owner, $target);
    }

    public function save(Restriction $restriction): void
    {
        $this->store->save($restriction);
    }

    public function remove(string $owner, Target $target): void
    {
        $this->store->remove($owner, $target);
    }

    public function restrictionsOf(string $owner): array
    {
        return $this->store->restrictionsOf($owner);
    }

    public function countRestrictionsOf(string $owner): int
    {
        return $this->store->countRestrictionsOf($owner);
    }

    public function between(string $member, string $other): array
    {
        return $this->store->between($member, $other);
    }

    public function restrictionsOn(array $targets, array $owners): array
    {
        ++$this->reads;
        $this->lists($targets, $owners);

        return $this->store->restrictionsOn($targets, $owners);
    }

    public function findFilter(string $owner, string $id): ?KeywordFilter
    {
        return $this->store->findFilter($owner, $id);
    }

    public function saveFilter(KeywordFilter $filter): void
    {
        $this->store->saveFilter($filter);
    }

    public function removeFilter(string $owner, string $id): void
    {
        $this->store->removeFilter($owner, $id);
    }

    public function filtersOf(string $owner): array
    {
        return $this->store->filtersOf($owner);
    }

    public function filtersFor(array $owners): array
    {
        ++$this->reads;
        $this->lists($owners);

        return $this->store->filtersFor($owners);
    }

    public function forget(string $member): void
    {
        $this->store->forget($member);
    }

    public function purgeExpired(DateTimeImmutable $now): int
    {
        return $this->store->purgeExpired($now);
    }

    /**
     * A store may bind each list as the parameters of one query: the keys follow one another from zero.
     *
     * @param array<array-key, mixed> ...$lists
     */
    private function lists(array ...$lists): void
    {
        foreach ($lists as $list) {
            if (!array_is_list($list)) {
                throw new LogicException('The store was given an array that is not a list.');
            }
        }
    }
}
