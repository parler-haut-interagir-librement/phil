<?php

declare(strict_types=1);

namespace Phil\PageProtection;

use DateTimeImmutable;
use Phil\PageProtection\Contract\ProtectionStoreInterface;

/**
 * The protections in memory, for tests and scripts.
 */
final class InMemoryProtectionStore implements ProtectionStoreInterface
{
    /** @var array<string, array<string, Protection>> the protections by subject, then gesture */
    private array $protections = [];

    public function find(string $subject, Gesture $gesture): ?Protection
    {
        return $this->protections[$subject][$gesture->value] ?? null;
    }

    public function ofSubjects(array $subjects): array
    {
        $found = [];

        foreach ($subjects as $subject) {
            foreach ($this->protections[$subject] ?? [] as $protection) {
                $found[] = $protection;
            }
        }

        return $found;
    }

    public function save(Protection $protection): void
    {
        $this->protections[$protection->subject][$protection->gesture->value] = $protection;
    }

    public function remove(string $subject, Gesture $gesture): void
    {
        unset($this->protections[$subject][$gesture->value]);

        if ([] === ($this->protections[$subject] ?? [])) {
            unset($this->protections[$subject]);
        }
    }

    public function expired(DateTimeImmutable $at, int $limit): array
    {
        $expired = [];

        foreach ($this->protections as $byGesture) {
            foreach ($byGesture as $protection) {
                if ($protection->hasExpiredAt($at)) {
                    $expired[] = $protection;
                }
            }
        }

        usort($expired, static fn (Protection $a, Protection $b): int => $a->until <=> $b->until);

        return \array_slice($expired, 0, $limit);
    }

    public function replaceMember(string $member, string $replacement): int
    {
        $changed = 0;

        foreach ($this->protections as $subject => $byGesture) {
            foreach ($byGesture as $gesture => $protection) {
                if ($protection->protectedBy === $member) {
                    $this->protections[$subject][$gesture] = $protection->withProtector($replacement);
                    ++$changed;
                }
            }
        }

        return $changed;
    }
}
