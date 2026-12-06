<?php

declare(strict_types=1);

namespace Phil\IdeasBundle\Application;

use Phil\IdeasBundle\Domain\Enum\IdeaAction;
use Phil\IdeasBundle\Domain\Enum\IdeaStatus;
use Phil\IdeasBundle\Domain\Event\IdeaDeleted;
use Phil\IdeasBundle\Domain\Event\IdeaRevised;
use Phil\IdeasBundle\Domain\Event\IdeaSubmitted;
use Phil\IdeasBundle\Domain\Exception\ActionNotAllowed;
use Phil\IdeasBundle\Domain\Exception\IdeaNotFound;
use Phil\IdeasBundle\Domain\Identifier;
use Phil\IdeasBundle\Domain\Model\Idea;
use Psr\Clock\ClockInterface;
use Psr\EventDispatcher\EventDispatcherInterface;
use Symfony\Component\Uid\Ulid;

/**
 * Submitting, revising, showing and deleting ideas.
 *
 * The policy decides who submits on a board. The author revises and deletes their idea while it is open, a moderator
 * at any time; an idea that duplicates point to, or that an open consultation offers, is not deleted. Each change is
 * dispatched as a PSR-14 event that carries identifiers only. The service holds no state between calls.
 */
final readonly class Ideas
{
    public function __construct(
        private IdeaBox $box,
        private ClockInterface $clock,
        private ?EventDispatcherInterface $events = null,
    ) {
    }

    /**
     * Submits an idea to a board, open and without supports: the author does not support their own idea.
     *
     * @throws ActionNotAllowed when the policy refuses the author
     */
    public function submit(string $author, string $board, string $title, string $body): Idea
    {
        $author = Identifier::member($author);
        $board = Identifier::board($board);
        $this->box->allow(IdeaAction::Submit, $author, $board);
        $now = $this->clock->now();
        $idea = new Idea(new Ulid()->toBase32(), $board, $author, $title, $body, $now);
        $this->box->rekey($idea, $now);
        $this->box->repository->save($idea);
        $this->events?->dispatch(new IdeaSubmitted($idea->id(), $board, $author));

        return $idea;
    }

    /**
     * Changes the title and the text: the author while the idea is open, or a moderator.
     *
     * @throws ActionNotAllowed
     */
    public function revise(string $member, string $ideaId, string $title, string $body): Idea
    {
        $idea = $this->box->liveIdea($ideaId);
        $this->authorWhileOpenOrModerator($idea, Identifier::member($member), 'revises');
        $idea->revise($title, $body, $this->clock->now());
        $this->box->repository->save($idea);
        $this->events?->dispatch(new IdeaRevised($idea->id()));

        return $idea;
    }

    /**
     * Deletes the idea with its supports and its history: the author while the idea is open, or a moderator.
     *
     * @throws ActionNotAllowed when duplicates point to it, or an open consultation offers it
     */
    public function delete(string $member, string $ideaId): void
    {
        $idea = $this->box->idea($ideaId);
        $this->authorWhileOpenOrModerator($idea, Identifier::member($member), 'deletes');

        if ($this->box->repository->countMergedInto($idea->id()) > 0) {
            throw ActionNotAllowed::because('Duplicates were merged into this idea: it is kept for them.');
        }

        $this->box->outsideConsultations($idea, 'deleted');
        $this->box->repository->remove($idea);
        $this->events?->dispatch(new IdeaDeleted($idea->id(), $idea->board()));
    }

    /**
     * The idea itself, merged or not.
     *
     * @throws IdeaNotFound
     */
    public function get(string $ideaId): Idea
    {
        return $this->box->idea($ideaId);
    }

    /**
     * The idea to show at an address: the idea a merged one points to, the idea itself otherwise.
     *
     * @throws IdeaNotFound
     */
    public function show(string $ideaId): Idea
    {
        $idea = $this->box->idea($ideaId);
        $canonical = $idea->mergedInto();

        return null === $canonical ? $idea : $this->box->idea($canonical);
    }

    /**
     * @throws ActionNotAllowed
     */
    private function authorWhileOpenOrModerator(Idea $idea, string $member, string $what): void
    {
        if ($this->box->moderates($member, $idea->board())) {
            return;
        }

        if ($idea->author() !== $member) {
            throw ActionNotAllowed::because(\sprintf('Only its author or a moderator %s an idea.', $what));
        }

        if (IdeaStatus::Open !== $idea->status()) {
            throw ActionNotAllowed::because(\sprintf('Its author %s an idea while it is open; a moderator, after.', $what));
        }
    }
}
