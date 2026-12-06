<?php

declare(strict_types=1);

namespace Phil\TrustLevelsBundle\Application\Contract;

use Phil\TrustLevels\Activity;

/**
 * What the application measured of its members: the counts of acts the ladder reads, and the members to evaluate.
 *
 * The application counts acts only — contributions approved, reports upheld —, never what a member reads.
 */
interface ActivitySourceInterface
{
    /**
     * The member's activity now, or null for a member the application does not know: nothing is evaluated then.
     */
    public function activityOf(string $member): ?Activity;

    /**
     * The members to evaluate, in a stable order: at most `$limit` of them, after the member `$after`, or from the
     * first when it is null. An empty list ends the run.
     *
     * @param positive-int $limit
     *
     * @return list<string>
     */
    public function members(?string $after, int $limit): array;
}
