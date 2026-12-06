<?php

declare(strict_types=1);

namespace Phil\IdeasBundle\Application;

use DateTimeImmutable;
use Phil\IdeasBundle\Application\Contract\BoardRulesInterface;
use Phil\IdeasBundle\Application\Contract\IdeasPolicyInterface;
use Phil\IdeasBundle\Domain\Contract\IdeaRepositoryInterface;
use Phil\IdeasBundle\Domain\Enum\IdeaAction;
use Phil\IdeasBundle\Domain\Event\ResponseThresholdReached;
use Phil\IdeasBundle\Domain\Exception\ActionNotAllowed;
use Phil\IdeasBundle\Domain\Exception\IdeaNotFound;
use Phil\IdeasBundle\Domain\Identifier;
use Phil\IdeasBundle\Domain\Model\Consultation;
use Phil\IdeasBundle\Domain\Model\Idea;
use Phil\Ranking\Ranker;
use Phil\Ranking\Sort;
use Psr\EventDispatcher\EventDispatcherInterface;

/**
 * What the services share: finding the ideas, the rights of a member on a board, the count, the threshold and the Hot
 * key of an idea. It holds no state between calls.
 *
 * @internal
 */
final readonly class IdeaBox
{
    /** The most open consultations of a board looked through for an idea. */
    public const int MAX_OPEN_CONSULTATIONS = 100;

    public function __construct(
        public IdeaRepositoryInterface $repository,
        public IdeasPolicyInterface $policy,
        public BoardRulesInterface $rules,
        private Ranker $ranker,
    ) {
    }

    /**
     * The idea itself, merged or not.
     */
    public function idea(string $id): Idea
    {
        return $this->repository->find(Identifier::id($id, 'idea')) ?? throw IdeaNotFound::of($id);
    }

    /**
     * The idea, which takes changes: not merged into another.
     *
     * @throws ActionNotAllowed when it is merged
     */
    public function liveIdea(string $id): Idea
    {
        $idea = $this->idea($id);

        if (null !== $idea->mergedInto()) {
            throw ActionNotAllowed::because('The idea was merged into another.');
        }

        return $idea;
    }

    /**
     * @throws ActionNotAllowed when the policy refuses the member the action on the board
     */
    public function allow(IdeaAction $action, string $member, string $board): void
    {
        $refusal = $this->policy->refusal($action, $member, $board);

        if (null !== $refusal) {
            throw ActionNotAllowed::because($refusal);
        }
    }

    public function moderates(string $member, string $board): bool
    {
        return $this->policy->moderates($member, $board);
    }

    /**
     * @throws ActionNotAllowed when the member does not moderate the board
     */
    public function moderator(string $member, string $board, string $what): void
    {
        if (!$this->moderates($member, $board)) {
            throw ActionNotAllowed::because(\sprintf('Only a moderator %s.', $what));
        }
    }

    /**
     * The open consultation of the board that offers the idea, if any.
     */
    public function consultationOf(Idea $idea): ?Consultation
    {
        foreach ($this->repository->openConsultations($idea->board(), self::MAX_OPEN_CONSULTATIONS) as $consultation) {
            if ($consultation->includes($idea->id())) {
                return $consultation;
            }
        }

        return null;
    }

    /**
     * @throws ActionNotAllowed when an open consultation offers the idea
     */
    public function outsideConsultations(Idea $idea, string $what): void
    {
        if ($this->consultationOf($idea) instanceof Consultation) {
            throw ActionNotAllowed::because(\sprintf('An idea of an open consultation is not %s.', $what));
        }
    }

    /**
     * Counts the supports of the idea again, marks the threshold when they reach it for the first time, and computes
     * the Hot key at the instant given.
     */
    public function recount(Idea $idea, DateTimeImmutable $now, ?EventDispatcherInterface $events): void
    {
        $idea->countSupports($this->repository->countSupports($idea->id()));
        $threshold = $this->rules->responseThreshold($idea->board());
        $reached = null !== $threshold && $idea->reachThreshold($threshold, $now);
        $this->rekey($idea, $now);
        $this->repository->save($idea);

        if ($reached) {
            $events?->dispatch(new ResponseThresholdReached($idea->id(), $idea->board()));
        }
    }

    /**
     * Computes the Hot key of the idea again, at the instant given.
     */
    public function rekey(Idea $idea, DateTimeImmutable $now): void
    {
        $entry = $idea->entry();
        $idea->rekey($this->ranker->key(Sort::Hot, $entry, $now), $now, $this->ranker->refreshUntil($entry));
    }
}
