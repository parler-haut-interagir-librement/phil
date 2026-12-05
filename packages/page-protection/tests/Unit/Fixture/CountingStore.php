<?php

declare(strict_types=1);

namespace Phil\PageProtection\Tests\Unit\Fixture;

use DateTimeImmutable;
use Phil\PageProtection\Contract\ProtectionStoreInterface;
use Phil\PageProtection\Gesture;
use Phil\PageProtection\InMemoryProtectionStore;
use Phil\PageProtection\Protection;

/**
 * A store in memory that keeps the subjects of each read of several subjects and the limit of each purge, and may give
 * the protections of several subjects in the reverse order.
 */
final class CountingStore implements ProtectionStoreInterface
{
    /** @var list<list<string>> */
    public array $reads = [];

    /** @var list<int> */
    public array $limits = [];

    private readonly InMemoryProtectionStore $inner;

    public function __construct(private readonly bool $reversed = false)
    {
        $this->inner = new InMemoryProtectionStore();
    }

    public function find(string $subject, Gesture $gesture): ?Protection
    {
        return $this->inner->find($subject, $gesture);
    }

    public function ofSubjects(array $subjects): array
    {
        $this->reads[] = $subjects;

        $found = $this->inner->ofSubjects($subjects);

        return $this->reversed ? array_reverse($found) : $found;
    }

    public function save(Protection $protection): void
    {
        $this->inner->save($protection);
    }

    public function remove(string $subject, Gesture $gesture): void
    {
        $this->inner->remove($subject, $gesture);
    }

    public function expired(DateTimeImmutable $at, int $limit): array
    {
        $this->limits[] = $limit;

        return $this->inner->expired($at, $limit);
    }

    public function replaceMember(string $member, string $replacement): int
    {
        return $this->inner->replaceMember($member, $replacement);
    }
}
