<?php

declare(strict_types=1);

namespace Phil\UserBlocks;

use DateTimeImmutable;
use Phil\UserBlocks\Contract\UserBlocksStoreInterface;

/**
 * The restrictions and keyword filters in memory, for tests and scripts, indexed by owner: they last as long as the
 * object.
 */
final class InMemoryUserBlocksStore implements UserBlocksStoreInterface
{
    /** @var array<string, array<string, Restriction>> by owner, then by target key */
    private array $restrictions = [];

    /** @var array<string, array<string, KeywordFilter>> by owner, then by identifier */
    private array $filters = [];

    public function find(string $owner, Target $target): ?Restriction
    {
        return $this->restrictions[$owner][$target->key()] ?? null;
    }

    public function save(Restriction $restriction): void
    {
        $this->restrictions[$restriction->owner][$restriction->target->key()] = $restriction;
    }

    public function remove(string $owner, Target $target): void
    {
        unset($this->restrictions[$owner][$target->key()]);
    }

    public function restrictionsOf(string $owner): array
    {
        return array_values($this->restrictions[$owner] ?? []);
    }

    public function countRestrictionsOf(string $owner): int
    {
        return \count($this->restrictions[$owner] ?? []);
    }

    public function between(string $member, string $other): array
    {
        return array_values(array_filter([
            $this->find($member, Target::member($other)),
            $this->find($other, Target::member($member)),
        ]));
    }

    public function restrictionsOn(array $targets, array $owners): array
    {
        $found = [];

        foreach ($owners as $owner) {
            foreach ($targets as $target) {
                $restriction = $this->find($owner, $target);

                if ($restriction instanceof Restriction) {
                    $found[] = $restriction;
                }
            }
        }

        return $found;
    }

    public function findFilter(string $owner, string $id): ?KeywordFilter
    {
        return $this->filters[$owner][$id] ?? null;
    }

    public function saveFilter(KeywordFilter $filter): void
    {
        $this->filters[$filter->owner][$filter->id] = $filter;
    }

    public function removeFilter(string $owner, string $id): void
    {
        unset($this->filters[$owner][$id]);
    }

    public function filtersOf(string $owner): array
    {
        return array_values($this->filters[$owner] ?? []);
    }

    public function filtersFor(array $owners): array
    {
        $found = [];

        foreach ($owners as $owner) {
            foreach ($this->filters[$owner] ?? [] as $filter) {
                $found[] = $filter;
            }
        }

        return $found;
    }

    public function forget(string $member): void
    {
        unset($this->restrictions[$member], $this->filters[$member]);
        $key = Target::member($member)->key();

        foreach (array_keys($this->restrictions) as $owner) {
            unset($this->restrictions[$owner][$key]);
        }
    }

    public function purgeExpired(DateTimeImmutable $now): int
    {
        $purged = 0;

        foreach ($this->restrictions as $owner => $restrictions) {
            foreach ($restrictions as $key => $restriction) {
                if (!$restriction->isActiveAt($now)) {
                    unset($this->restrictions[$owner][$key]);
                    ++$purged;
                }
            }
        }

        foreach ($this->filters as $owner => $filters) {
            foreach ($filters as $id => $filter) {
                if (!$filter->isActiveAt($now)) {
                    unset($this->filters[$owner][$id]);
                    ++$purged;
                }
            }
        }

        return $purged;
    }
}
