<?php

declare(strict_types=1);

namespace Phil\Competencies\Plan;

use Phil\Competencies\Exception\InvalidPlan;

/**
 * @internal the checks a template and a plan share on their targets
 */
final class Targets
{
    public const int MAX = 500;

    private function __construct()
    {
    }

    /**
     * @param list<Target> $targets
     *
     * @return list<Target>
     */
    public static function checked(array $targets): array
    {
        if ([] === $targets) {
            throw InvalidPlan::because('a plan aims at one competency at least');
        }

        if (\count($targets) > self::MAX) {
            throw InvalidPlan::because(\sprintf('a plan aims at %d competencies at most', self::MAX));
        }

        $seen = [];

        foreach ($targets as $target) {
            if (isset($seen[$target->competencyId])) {
                throw InvalidPlan::because(\sprintf('a plan aims at the competency "%s" once', $target->competencyId));
            }

            $seen[$target->competencyId] = true;
        }

        return $targets;
    }
}
