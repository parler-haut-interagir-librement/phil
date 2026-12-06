<?php

declare(strict_types=1);

namespace Phil\TrustLevelsBundle\Application;

use Generator;
use Phil\TrustLevels\Activity;
use Phil\TrustLevels\Exception\TrustLevelsExceptionInterface;
use Phil\TrustLevels\TrustChange;
use Phil\TrustLevels\TrustLevels;
use Phil\TrustLevelsBundle\Application\Contract\ActivitySourceInterface;
use Phil\TrustLevelsBundle\Application\Contract\MemberLocksInterface;
use Phil\TrustLevelsBundle\Application\Exception\ActivityUnavailable;

/**
 * Evaluates members from the activity the application measures, and sets levels by hand, each change of a member
 * under that member's lock: an evaluation never writes over a grant made at the same moment.
 *
 * The service holds no state between calls: one instance serves every request and message of a worker.
 */
final readonly class Evaluations
{
    public const int MAX_BATCH = 1000;

    public function __construct(
        private TrustLevels $trust,
        private ActivitySourceInterface $activities,
        private MemberLocksInterface $locks = new NoMemberLocks(),
    ) {
    }

    /**
     * Decides the member's level from the activity, and gives the change when the level moved. A member the activity
     * source does not know is left as it stands.
     */
    public function evaluate(string $member): ?TrustChange
    {
        return $this->locks->synchronized($member, function () use ($member): ?TrustChange {
            $activity = $this->activities->activityOf($member);

            return $activity instanceof Activity ? $this->trust->evaluate($member, $activity) : null;
        });
    }

    /**
     * Evaluates every member the activity source lists, page after page. A member whose identifier or activity the
     * library refuses is skipped and counted, the others still evaluated.
     *
     * @param int $batch how many members a page holds, 1 to {@see self::MAX_BATCH}
     */
    public function evaluateAll(int $batch = 500): EvaluationReport
    {
        $evaluated = 0;
        $changed = 0;
        $skipped = 0;

        foreach ($this->members($batch) as $member) {
            try {
                $change = $this->evaluate($member);
            } catch (TrustLevelsExceptionInterface) {
                ++$skipped;

                continue;
            }

            ++$evaluated;

            if ($change instanceof TrustChange) {
                ++$changed;
            }
        }

        return new EvaluationReport($evaluated, $changed, $skipped);
    }

    /**
     * Every member the activity source lists, page after page. The run stops at an empty page, at a page shorter than
     * the batch, or at a page that does not move past the member the previous one ended with.
     *
     * @param int $batch how many members a page holds, 1 to {@see self::MAX_BATCH}
     *
     * @return Generator<int, string>
     */
    public function members(int $batch = 500): Generator
    {
        $batch = max(1, min(self::MAX_BATCH, $batch));
        $after = null;

        do {
            $page = $this->activities->members($after, $batch);
            $last = array_last($page);

            if (null === $last || $last === $after) {
                return;
            }

            yield from $page;
            $after = $last;
        } while (\count($page) >= $batch);
    }

    /**
     * Grants a level by hand: the member stands at least there, whatever the activity, until released.
     */
    public function grant(string $member, string $level, string $by, string $reason): ?TrustChange
    {
        return $this->locks->synchronized($member, fn (): ?TrustChange => $this->trust->grant($member, $level, $by, $reason));
    }

    /**
     * Restricts the member by hand: the member stands at most there, whatever the activity, until released.
     */
    public function restrict(string $member, string $level, string $by, string $reason): ?TrustChange
    {
        return $this->locks->synchronized($member, fn (): ?TrustChange => $this->trust->restrict($member, $level, $by, $reason));
    }

    /**
     * Lifts the level set by hand and lets the activity decide again, at once.
     *
     * @throws ActivityUnavailable when the activity source does not know the member
     */
    public function release(string $member, string $reason): ?TrustChange
    {
        return $this->locks->synchronized($member, function () use ($member, $reason): ?TrustChange {
            $activity = $this->activities->activityOf($member);

            if (!$activity instanceof Activity) {
                throw ActivityUnavailable::forRelease();
            }

            return $this->trust->release($member, $reason, $activity);
        });
    }
}
