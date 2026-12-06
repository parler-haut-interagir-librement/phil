<?php

declare(strict_types=1);

namespace Phil\TrustLevelsBundle\Tests\Unit\Fixture;

use Override;
use Phil\TrustLevels\Activity;
use Phil\TrustLevelsBundle\Application\Contract\ActivitySourceInterface;

/**
 * An activity source over a fixed list of members, in the order given, that records the pages asked for; tests extend
 * it to change one answer.
 */
class ListedActivities implements ActivitySourceInterface
{
    /** @var list<array{?string, int}> */
    public array $pages = [];

    /**
     * @param array<string, Activity|null> $activities member => activity, null for a member listed but unknown
     */
    public function __construct(
        public array $activities = [],
    ) {
    }

    #[Override]
    public function activityOf(string $member): ?Activity
    {
        return $this->activities[$member] ?? null;
    }

    #[Override]
    public function members(?string $after, int $limit): array
    {
        $this->pages[] = [$after, $limit];
        $members = array_map(strval(...), array_keys($this->activities));
        $start = null === $after ? 0 : (int) array_search($after, $members, true) + 1;

        return \array_slice($members, $start, $limit);
    }
}
