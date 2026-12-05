<?php

declare(strict_types=1);

namespace Phil\PageProtection\Contract;

use DateTimeImmutable;
use Phil\PageProtection\Gesture;
use Phil\PageProtection\Protection;

/**
 * Where the protections live: at most one for each subject and gesture, the latest saved replacing the former.
 */
interface ProtectionStoreInterface
{
    public function find(string $subject, Gesture $gesture): ?Protection;

    /**
     * Every protection of these subjects, of every gesture, ended ones included, in one read.
     *
     * @param list<string> $subjects
     *
     * @return list<Protection>
     */
    public function ofSubjects(array $subjects): array;

    /**
     * Keeps the protection, replacing the one of the same subject and gesture.
     */
    public function save(Protection $protection): void;

    public function remove(string $subject, Gesture $gesture): void;

    /**
     * Up to `$limit` protections whose end is at or before that instant, the oldest ends first.
     *
     * @param positive-int $limit
     *
     * @return list<Protection>
     */
    public function expired(DateTimeImmutable $at, int $limit): array;

    /**
     * Gives the protections a member set to another identifier, and says how many changed.
     */
    public function replaceMember(string $member, string $replacement): int;
}
