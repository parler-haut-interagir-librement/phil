<?php

declare(strict_types=1);

namespace Phil\CarpoolBundle\Infrastructure\UserBlocks;

use Override;
use Phil\CarpoolBundle\Application\Contract\MemberMeetings;
use Phil\UserBlocks\Contract\UserBlocksStoreInterface;
use Phil\UserBlocks\Restriction;
use Phil\UserBlocks\RestrictionLevel;
use Phil\UserBlocks\Target;
use Psr\Clock\ClockInterface;

/**
 * The blocks of `phil/user-blocks`, both ways: who the member blocked, and who blocked them. Its members are never
 * named by an email address, so neither are those of the carpool.
 */
final readonly class BlockedMembers implements MemberMeetings
{
    private const int BATCH = 500;

    public function __construct(
        private UserBlocksStoreInterface $blocks,
        private ClockInterface $clock,
    ) {
    }

    #[Override]
    public function keptApart(string $member, array $others): array
    {
        $apart = [];

        foreach ($this->blocks($this->blocks->restrictionsOf($member)) as $block) {
            $apart[] = $block->target->value;
        }

        foreach (array_chunk($others, self::BATCH) as $owners) {
            foreach ($this->blocks($this->blocks->restrictionsOn([Target::member($member)], $owners)) as $block) {
                $apart[] = $block->owner;
            }
        }

        return array_values(array_intersect($others, $apart));
    }

    /**
     * @param list<Restriction> $restrictions
     *
     * @return array<int, Restriction>
     */
    private function blocks(array $restrictions): array
    {
        $now = $this->clock->now();

        return array_filter($restrictions, static fn (Restriction $restriction): bool => RestrictionLevel::Block === $restriction->level && $restriction->isActiveAt($now));
    }
}
