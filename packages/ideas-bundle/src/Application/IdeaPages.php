<?php

declare(strict_types=1);

namespace Phil\IdeasBundle\Application;

use Phil\IdeasBundle\Domain\Enum\IdeaSort;
use Phil\IdeasBundle\Domain\Enum\IdeaStatus;
use Phil\IdeasBundle\Domain\Identifier;
use Phil\IdeasBundle\Domain\Model\Idea;

/**
 * The lists of a board: its ideas sorted Hot, Top, New or Active, filtered by status, and its roadmap, the ideas
 * planned and in progress. Merged ideas are never listed. The service holds no state between calls.
 */
final readonly class IdeaPages
{
    public function __construct(
        private IdeaBox $box,
    ) {
    }

    /**
     * The ideas of a board in the order asked, then the newest first.
     *
     * @param ?list<IdeaStatus> $statuses the statuses kept, every one but merged when null
     *
     * @return list<Idea>
     */
    public function list(string $board, IdeaSort $sort = IdeaSort::Hot, ?array $statuses = null, int $limit = 50, int $offset = 0): array
    {
        Identifier::page($limit, $offset);

        return $this->box->repository->list(Identifier::board($board), $sort, $statuses, $limit, $offset);
    }

    /**
     * The roadmap of a board: the ideas planned and in progress, the most supported first unless asked otherwise.
     *
     * @return list<Idea>
     */
    public function roadmap(string $board, IdeaSort $sort = IdeaSort::Top, int $limit = 50, int $offset = 0): array
    {
        return $this->list($board, $sort, IdeaStatus::roadmap(), $limit, $offset);
    }
}
