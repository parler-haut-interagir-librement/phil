<?php

declare(strict_types=1);

namespace Phil\IdeasBundle\Application;

use Phil\IdeasBundle\Domain\Enum\IdeaAction;
use Phil\IdeasBundle\Domain\Event\IdeaSupported;
use Phil\IdeasBundle\Domain\Event\SupportWithdrawn;
use Phil\IdeasBundle\Domain\Exception\ActionNotAllowed;
use Phil\IdeasBundle\Domain\Exception\IdeaNotFound;
use Phil\IdeasBundle\Domain\Exception\InvalidIdea;
use Phil\IdeasBundle\Domain\Exception\SupportRefused;
use Phil\IdeasBundle\Domain\Identifier;
use Phil\IdeasBundle\Domain\Model\Idea;
use Phil\IdeasBundle\Domain\Model\Support;
use Psr\Clock\ClockInterface;
use Psr\EventDispatcher\EventDispatcherInterface;

/**
 * Supporting ideas and withdrawing supports. A support is never against, one per member and idea, never for one's own
 * idea; the count is read again from the store after each change. On a board with a budget, a member has so many
 * supports active at once, counted again after the support is added so that two requests at once never spend one
 * more: a done or declined idea gives its supports back. The first support that brings an idea to
 * its board's response threshold dispatches ResponseThresholdReached, once. The service holds no state between calls.
 */
final readonly class Supports
{
    public function __construct(
        private IdeaBox $box,
        private ClockInterface $clock,
        private ?EventDispatcherInterface $events = null,
    ) {
    }

    /**
     * Supports the idea, and returns it with its count; supporting it twice changes nothing.
     *
     * @throws ActionNotAllowed when the policy refuses the member, or the idea was merged
     * @throws IdeaNotFound     when there is no such idea, or it was deleted meanwhile
     * @throws SupportRefused   when the idea is the member's own or no longer considered, or the budget is spent
     */
    public function support(string $member, string $ideaId): Idea
    {
        $member = Identifier::member($member);
        $idea = $this->box->liveIdea($ideaId);
        $this->box->allow(IdeaAction::Support, $member, $idea->board());

        if ($idea->author() === $member) {
            throw SupportRefused::because('A member supports the ideas of others.');
        }

        if ($this->box->repository->support($idea->id(), $member) instanceof Support) {
            return $idea;
        }

        if (!$idea->status()->isConsidered()) {
            throw SupportRefused::because(\sprintf('A %s idea takes no more supports.', $idea->status()->value));
        }

        $budget = $this->box->rules->supportBudget($idea->board());

        if (null !== $budget && $this->box->repository->countActiveSupportsBy($member, $idea->board()) >= $budget) {
            throw SupportRefused::because(\sprintf('A member has %d supports at a time on this board: withdraw one first.', $budget));
        }

        $now = $this->clock->now();

        if (!$this->box->repository->saveSupport(new Support($idea->id(), $idea->board(), $member, $now))) {
            // Another request of the member supported the idea meanwhile: supporting it twice changes nothing.
            return $idea;
        }

        // The budget is counted again once the support is in: of two requests that spend the last support at once, each
        // sees the other's, and each takes its own back. The member is never past the budget, and tries again.
        if (null !== $budget && $this->box->repository->countActiveSupportsBy($member, $idea->board()) > $budget) {
            $this->takeBack($idea->id(), $member);

            throw SupportRefused::because(\sprintf('A member has %d supports at a time on this board: withdraw one first.', $budget));
        }

        $supported = $this->box->recount($idea, $now, $this->events, active: true);

        if (!$supported instanceof Idea) {
            $this->takeBack($idea->id(), $member);

            throw IdeaNotFound::of($ideaId);
        }

        $this->events?->dispatch(new IdeaSupported($idea->id(), $member));

        return $supported;
    }

    /**
     * Withdraws the member's support, and returns the idea with its count; withdrawing none changes nothing.
     *
     * @throws ActionNotAllowed when the idea was merged
     * @throws IdeaNotFound     when there is no such idea, or it was deleted meanwhile
     */
    public function withdraw(string $member, string $ideaId): Idea
    {
        $member = Identifier::member($member);
        $idea = $this->box->liveIdea($ideaId);
        $support = $this->box->repository->support($idea->id(), $member);

        if (!$support instanceof Support) {
            return $idea;
        }

        $this->box->repository->removeSupport($support);
        $left = $this->box->recount($idea, $this->clock->now(), $this->events) ?? throw IdeaNotFound::of($ideaId);
        $this->events?->dispatch(new SupportWithdrawn($idea->id(), $member));

        return $left;
    }

    /**
     * The ideas among those given that the member supports, in the order given: what a list shows as pressed, in one
     * query.
     *
     * @param list<string> $ideaIds at most 200
     *
     * @return list<string>
     */
    public function supportedAmong(string $member, array $ideaIds): array
    {
        if (\count($ideaIds) > Identifier::MAX_PAGE) {
            throw InvalidIdea::because(\sprintf('At most %d ideas at a time.', Identifier::MAX_PAGE));
        }

        return $this->box->repository->supportedAmong(Identifier::member($member), array_values(array_unique(array_map(static fn (string $id): string => Identifier::id($id, 'idea'), $ideaIds))));
    }

    /**
     * The supports the member may still give on the board; null when the board sets no budget.
     */
    public function remaining(string $member, string $board): ?int
    {
        $board = Identifier::board($board);
        $budget = $this->box->rules->supportBudget($board);

        return null === $budget ? null : max(0, $budget - $this->box->repository->countActiveSupportsBy(Identifier::member($member), $board));
    }

    /**
     * Removes the support this request just added, unless another removed it since.
     */
    private function takeBack(string $ideaId, string $member): void
    {
        $support = $this->box->repository->support($ideaId, $member);

        if ($support instanceof Support) {
            $this->box->repository->removeSupport($support);
        }
    }
}
