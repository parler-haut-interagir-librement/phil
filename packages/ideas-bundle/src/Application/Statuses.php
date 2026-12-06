<?php

declare(strict_types=1);

namespace Phil\IdeasBundle\Application;

use Phil\IdeasBundle\Domain\Enum\IdeaStatus;
use Phil\IdeasBundle\Domain\Event\IdeaResponded;
use Phil\IdeasBundle\Domain\Event\IdeaStatusChanged;
use Phil\IdeasBundle\Domain\Exception\ActionNotAllowed;
use Phil\IdeasBundle\Domain\Exception\InvalidIdea;
use Phil\IdeasBundle\Domain\Identifier;
use Phil\IdeasBundle\Domain\Model\Idea;
use Phil\IdeasBundle\Domain\Model\IdeaUpdate;
use Psr\Clock\ClockInterface;
use Psr\EventDispatcher\EventDispatcherInterface;
use Symfony\Component\Uid\Ulid;

/**
 * What moderators say of an idea: its public status, with a reason that becomes its official response, and responses
 * that leave the status as it was. A declined idea always says why. Each change is kept in the idea's public history.
 * When an idea stops being considered, or is considered again, its supports change sides in one update: those of a
 * done or declined idea no longer count against the budgets, and those of an idea considered again count again, even
 * past a budget spent meanwhile. The service holds no state between calls.
 */
final readonly class Statuses
{
    public function __construct(
        private IdeaBox $box,
        private ClockInterface $clock,
        private ?EventDispatcherInterface $events = null,
    ) {
    }

    /**
     * Gives the idea another status, with a reason when one is given, required to decline. A moderator.
     *
     * @throws ActionNotAllowed when the member does not moderate, the idea was merged, or the status is the same or merged
     * @throws InvalidIdea      when an idea is declined without a reason
     */
    public function change(string $member, string $ideaId, IdeaStatus $status, ?string $reason = null): Idea
    {
        $member = Identifier::member($member);
        $idea = $this->box->liveIdea($ideaId);
        $this->box->moderator($member, $idea->board(), 'changes the status of an idea');
        $reason = null === $reason || '' === trim($reason) ? null : Identifier::response($reason);

        if (IdeaStatus::Declined === $status && null === $reason) {
            throw InvalidIdea::because('A declined idea says why.');
        }

        $from = $idea->status();
        $now = $this->clock->now();
        $idea->moveTo($status, $now);

        if (null !== $reason) {
            $idea->respond($reason, $member, $now);
        }

        if ($from->isConsidered() !== $status->isConsidered()) {
            $this->box->repository->activateSupports($idea->id(), $status->isConsidered());
        }

        $this->box->rekey($idea, $now);
        $this->box->repository->save($idea);
        $this->box->repository->saveUpdate(new IdeaUpdate(new Ulid()->toBase32(), $idea->id(), $member, $from, $status, $reason, $now));
        $this->events?->dispatch(new IdeaStatusChanged($idea->id(), $from->value, $status->value));

        if (null !== $reason) {
            $this->events?->dispatch(new IdeaResponded($idea->id()));
        }

        return $idea;
    }

    /**
     * Gives the idea an official response without changing its status. A moderator.
     *
     * @throws ActionNotAllowed when the member does not moderate, or the idea was merged
     */
    public function respond(string $member, string $ideaId, string $response): Idea
    {
        $member = Identifier::member($member);
        $idea = $this->box->liveIdea($ideaId);
        $this->box->moderator($member, $idea->board(), 'responds to an idea');
        $now = $this->clock->now();
        $idea->respond($response, $member, $now);
        $this->box->rekey($idea, $now);
        $this->box->repository->save($idea);
        $this->box->repository->saveUpdate(new IdeaUpdate(new Ulid()->toBase32(), $idea->id(), $member, null, null, $idea->response(), $now));
        $this->events?->dispatch(new IdeaResponded($idea->id()));

        return $idea;
    }

    /**
     * The ideas of a board that reached the response threshold and await a response, the earliest first.
     *
     * @return list<Idea>
     */
    public function awaitingResponse(string $board, int $limit = 50, int $offset = 0): array
    {
        Identifier::page($limit, $offset);

        return $this->box->repository->awaitingResponse(Identifier::board($board), $limit, $offset);
    }

    /**
     * The public history of an idea: its changes of status and its responses, the oldest first.
     *
     * @return list<IdeaUpdate>
     */
    public function history(string $ideaId, int $limit = 50, int $offset = 0): array
    {
        Identifier::page($limit, $offset);

        return $this->box->repository->updatesOf($this->box->idea($ideaId)->id(), $limit, $offset);
    }
}
