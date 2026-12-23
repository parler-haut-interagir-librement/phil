<?php

declare(strict_types=1);

namespace Phil\RoadmapBundle\Infrastructure\Policy;

use Override;
use Phil\RoadmapBundle\Application\Contract\RoadmapPolicyInterface;

/**
 * The editors named in the configuration: those of every board, and those of a board.
 */
final readonly class ConfiguredRoadmapPolicy implements RoadmapPolicyInterface
{
    /**
     * @param list<string>                $editors      the members who edit every roadmap
     * @param array<string, list<string>> $boardEditors the members who edit a roadmap, by board key
     */
    public function __construct(
        private array $editors = [],
        private array $boardEditors = [],
    ) {
    }

    #[Override]
    public function edits(string $member, string $board): bool
    {
        return \in_array($member, $this->editors, true) || \in_array($member, $this->boardEditors[$board] ?? [], true);
    }
}
