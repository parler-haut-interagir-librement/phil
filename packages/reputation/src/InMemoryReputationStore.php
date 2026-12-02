<?php

declare(strict_types=1);

namespace Phil\Reputation;

use Phil\Reputation\Contract\ReputationStoreInterface;

/**
 * The ledger in memory, for tests and scripts, indexed by member: it lasts as long as the object.
 */
final class InMemoryReputationStore implements ReputationStoreInterface
{
    /** @var array<string, array<string, Entry>> by member, then by identifier */
    private array $ledgers = [];

    /** @var array<string, string> the member of each entry, by identifier */
    private array $members = [];

    public function find(string $id): ?Entry
    {
        $member = $this->members[$id] ?? null;

        return null === $member ? null : $this->ledgers[$member][$id];
    }

    public function add(Entry $entry): void
    {
        if (($this->members[$entry->id] ?? $entry->member) !== $entry->member) {
            $this->remove($entry->id);
        }

        $this->ledgers[$entry->member][$entry->id] = $entry;
        $this->members[$entry->id] = $entry->member;
    }

    public function remove(string $id): void
    {
        $member = $this->members[$id] ?? null;

        if (null !== $member) {
            unset($this->ledgers[$member][$id], $this->members[$id]);
        }
    }

    public function entriesOf(string $member): array
    {
        return array_values($this->ledgers[$member] ?? []);
    }

    public function recognitionsBetween(string $by, string $member, string $day): array
    {
        return array_values(array_filter(
            $this->ledgers[$member] ?? [],
            static fn (Entry $entry): bool => EntryType::Recognition === $entry->type && $entry->by === $by && $entry->day === $day,
        ));
    }

    public function membersRecognizedBy(string $by): array
    {
        $members = [];

        foreach ($this->ledgers as $ledger) {
            foreach ($ledger as $entry) {
                if (EntryType::Correction !== $entry->type && $entry->by === $by) {
                    $members[] = $entry->member;

                    break;
                }
            }
        }

        return $members;
    }

    public function forgetBy(string $by): void
    {
        foreach ($this->ledgers as $ledger) {
            foreach ($ledger as $entry) {
                if (EntryType::Correction !== $entry->type && $entry->by === $by) {
                    $this->remove($entry->id);
                }
            }
        }
    }

    public function forgetMember(string $member): void
    {
        foreach ($this->ledgers[$member] ?? [] as $entry) {
            unset($this->members[$entry->id]);
        }

        unset($this->ledgers[$member]);
    }
}
