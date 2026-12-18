<?php

declare(strict_types=1);

namespace Phil\ModerationBundle\Domain\Contract;

use Phil\ModerationBundle\Domain\ValueObject\Appeal;
use Phil\ModerationBundle\Domain\ValueObject\MemberId;

/**
 * Where the appeals are kept: one per decision.
 */
interface AppealRepository
{
    public function add(Appeal $appeal): void;

    /**
     * Keeps the outcome of an appeal that was still open.
     *
     * @return bool false when it was no longer open: another reviewer resolved it first
     */
    public function resolve(Appeal $appeal): bool;

    /**
     * @phpstan-impure
     */
    public function find(string $id): ?Appeal;

    /**
     * @phpstan-impure
     */
    public function forDecision(string $decisionId): ?Appeal;

    /**
     * The open appeals on targets of the types given or of every type, the earliest first.
     *
     * @param positive-int     $limit
     * @param non-negative-int $offset
     * @param list<string>     $types
     *
     * @return list<Appeal>
     *
     * @phpstan-impure
     */
    public function open(int $limit, int $offset = 0, array $types = []): array;

    /**
     * @param list<string> $types
     *
     * @phpstan-impure
     */
    public function countOpen(array $types = []): int;

    /**
     * The appeals the member filed, the latest first.
     *
     * @return list<Appeal>
     *
     * @phpstan-impure
     */
    public function filedBy(MemberId $appellant): array;

    /**
     * Deletes the appeals the member filed.
     *
     * @return int how many were deleted
     */
    public function erase(MemberId $appellant): int;

    /**
     * Removes the member from the appeals they reviewed, which stay with the role.
     *
     * @return int how many were changed
     */
    public function forgetReviewer(MemberId $reviewer): int;
}
