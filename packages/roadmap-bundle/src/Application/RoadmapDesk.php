<?php

declare(strict_types=1);

namespace Phil\RoadmapBundle\Application;

use Phil\IdeasBundle\Domain\Contract\IdeaRepositoryInterface;
use Phil\IdeasBundle\Domain\Model\Idea;
use Phil\RoadmapBundle\Application\Contract\RoadmapPolicyInterface;
use Phil\RoadmapBundle\Domain\Contract\RoadmapRepositoryInterface;
use Phil\RoadmapBundle\Domain\Exception\ActionNotAllowed;
use Phil\RoadmapBundle\Domain\Exception\RoadmapItemNotFound;
use Phil\RoadmapBundle\Domain\Identifier;
use Phil\RoadmapBundle\Domain\Model\RoadmapItem;

/**
 * What the services of the roadmap share: the store, the policy, the ideas of phil/ideas-bundle, and the
 * synchronization of their statuses when it is on. It holds no state between calls.
 */
final readonly class RoadmapDesk
{
    /** The most ideas linked to one item. */
    public const int MAX_LINKS = 50;

    public function __construct(
        public RoadmapRepositoryInterface $repository,
        private RoadmapPolicyInterface $policy,
        public IdeaRepositoryInterface $ideas,
        public ?IdeaStatusSync $sync = null,
    ) {
    }

    /**
     * @throws RoadmapItemNotFound
     */
    public function item(string $id): RoadmapItem
    {
        return $this->repository->find(Identifier::id($id, 'item')) ?? throw RoadmapItemNotFound::of($id);
    }

    /**
     * @throws ActionNotAllowed when the member does not edit the board
     */
    public function editor(string $member, string $board, string $what): void
    {
        if (!$this->policy->edits($member, $board)) {
            throw ActionNotAllowed::because(\sprintf('Only an editor of the roadmap %s.', $what));
        }
    }

    public function edits(string $member, string $board): bool
    {
        return $this->policy->edits($member, $board);
    }

    /**
     * The ideas linked to the item, in the order they were linked; an idea gone from the store is left out.
     *
     * @return list<Idea>
     */
    public function ideasOf(RoadmapItem $item): array
    {
        $ideas = [];

        foreach ($this->repository->linksOf($item->id(), self::MAX_LINKS) as $link) {
            $idea = $this->ideas->find($link->ideaId());

            if ($idea instanceof Idea) {
                $ideas[] = $idea;
            }
        }

        return $ideas;
    }

    /**
     * Keeps on the item the sum of the supports of its ideas, read again from phil/ideas-bundle, and saves it.
     */
    public function recount(RoadmapItem $item): void
    {
        $supports = 0;

        foreach ($this->ideasOf($item) as $idea) {
            $supports += $idea->supports();
        }

        $item->countSupports($supports);
        $this->repository->save($item);
    }

    /**
     * Checks, before anything is written, that the member may change the statuses of the ideas when they follow.
     */
    public function allowSync(string $member, RoadmapItem $item): void
    {
        $this->sync?->allow($member, $item->board());
    }

    /**
     * Gives the ideas of the item the status it says, when the statuses follow the roadmap.
     *
     * @param list<Idea> $ideas
     */
    public function syncIdeas(string $member, RoadmapItem $item, array $ideas): void
    {
        $this->sync?->apply($member, $item, $ideas);
    }
}
