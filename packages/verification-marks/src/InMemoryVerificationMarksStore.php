<?php

declare(strict_types=1);

namespace Phil\VerificationMarks;

use DateTimeImmutable;
use Phil\VerificationMarks\Contract\VerificationMarksStoreInterface;

/**
 * The store of the tests and of an application that keeps its marks for one request only. Marks are kept in the order
 * they were first saved, which is the order they were issued.
 */
final class InMemoryVerificationMarksStore implements VerificationMarksStoreInterface
{
    /** @var array<string, Mark> */
    private array $marks = [];

    /** @var array<string, array<string, DomainChallenge>> the challenges by subject key, then by domain */
    private array $challenges = [];

    public function find(string $mark): ?Mark
    {
        return $this->marks[$mark] ?? null;
    }

    public function save(Mark $mark): void
    {
        $this->marks[$mark->id] = $mark;
    }

    public function marksOf(SubjectRef $subject): array
    {
        return array_values(array_filter($this->marks, static fn (Mark $mark): bool => $mark->subject->equals($subject)));
    }

    public function findStanding(SubjectRef $subject, Kind $kind, string $claim): ?Mark
    {
        foreach ($this->marksOf($subject) as $mark) {
            if ($mark->isStanding() && $kind === $mark->kind && $claim === $mark->claim) {
                return $mark;
            }
        }

        return null;
    }

    public function countStanding(SubjectRef $subject): int
    {
        return \count(array_filter($this->marksOf($subject), static fn (Mark $mark): bool => $mark->isStanding()));
    }

    public function subjectsWith(Kind $kind, int $limit, int $offset): array
    {
        $subjects = [];

        foreach ($this->marks as $mark) {
            if ($mark->isStanding() && $kind === $mark->kind) {
                $subjects[$mark->subject->key()] = $mark->subject;
            }
        }

        return \array_slice(array_values($subjects), $offset, $limit);
    }

    public function provenCheckedBefore(DateTimeImmutable $before, int $limit): array
    {
        $due = array_filter($this->marks, static fn (Mark $mark): bool => $mark->isStanding() && $mark->kind->isProven() && $mark->checkedAt < $before);
        usort($due, static fn (Mark $a, Mark $b): int => $a->checkedAt <=> $b->checkedAt);

        return \array_slice($due, 0, $limit);
    }

    public function saveChallenge(DomainChallenge $challenge): void
    {
        $this->challenges[$challenge->subject->key()][$challenge->proof->domain] = $challenge;
    }

    public function findChallenge(SubjectRef $subject, string $domain): ?DomainChallenge
    {
        return $this->challenges[$subject->key()][$domain] ?? null;
    }

    public function deleteChallenge(SubjectRef $subject, string $domain): void
    {
        unset($this->challenges[$subject->key()][$domain]);
    }

    public function marksInvolving(string $member): array
    {
        return array_values(array_filter($this->marks, static fn (Mark $mark): bool => $member === $mark->issuer || $member === $mark->revokedBy));
    }

    public function forgetSubject(SubjectRef $subject): void
    {
        $this->marks = array_filter($this->marks, static fn (Mark $mark): bool => !$mark->subject->equals($subject));
        unset($this->challenges[$subject->key()]);
    }

    public function forgetMember(string $member): void
    {
        $this->marks = array_map(static fn (Mark $mark): Mark => $mark->withoutMember($member), $this->marks);
    }
}
