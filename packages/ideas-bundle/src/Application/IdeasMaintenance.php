<?php

declare(strict_types=1);

namespace Phil\IdeasBundle\Application;

use Phil\IdeasBundle\Domain\Exception\InvalidIdea;
use Phil\IdeasBundle\Domain\Identifier;
use Phil\IdeasBundle\Domain\Model\Idea;
use Psr\Clock\ClockInterface;
use Psr\EventDispatcher\EventDispatcherInterface;

/**
 * The work an application schedules: the refreshing of the stored Hot keys still decaying, and the forgetting of an
 * erased member. Each call does a bounded batch; the service holds no state between calls.
 */
final readonly class IdeasMaintenance
{
    /** The most rows one batch reads. */
    public const int MAX_BATCH = 1000;

    /** The supports of an erased member removed at a time. */
    public const int FORGET_BATCH = 500;

    /** The member the ideas of an erased account go to by default. */
    public const string STAND_IN = 'deleted-member';

    private string $standIn;

    /**
     * @param string $standIn the member the ideas, updates and consultations of an erased account are given to
     */
    public function __construct(
        private IdeaBox $box,
        private ClockInterface $clock,
        private ?EventDispatcherInterface $events = null,
        string $standIn = self::STAND_IN,
    ) {
        $this->standIn = Identifier::member($standIn);
    }

    /**
     * Computes again the Hot keys stored before they settle to zero, the oldest first, and returns how many.
     */
    public function refreshKeys(int $limit = 500): int
    {
        if ($limit < 1 || $limit > self::MAX_BATCH) {
            throw InvalidIdea::because(\sprintf('A batch handles 1 to %d rows.', self::MAX_BATCH));
        }

        $now = $this->clock->now();
        $ideas = $this->box->repository->staleKeys($limit);

        foreach ($ideas as $idea) {
            $this->box->rekey($idea, $now);
            $this->box->repository->save($idea);
        }

        return \count($ideas);
    }

    /**
     * What the ideas hold about a member, for an access request: the ideas they wrote, the ideas they support, and, as a
     * moderator, the changes of status and responses they wrote and the consultations they opened or closed.
     *
     * @return array{ideas: list<array<string, mixed>>, supports: list<array<string, mixed>>, updates: list<array<string, mixed>>, consultations: list<array<string, mixed>>}
     */
    public function export(string $member): array
    {
        $member = Identifier::member($member);
        $repository = $this->box->repository;
        $ideas = [];
        $supports = [];
        $updates = [];
        $consultations = [];
        $after = null;

        while ([] !== $page = $repository->ideasBy($member, self::MAX_BATCH, $after)) {
            foreach ($page as $idea) {
                $after = $idea->id();
                $ideas[] = [
                    'id' => $after,
                    'board' => $idea->board(),
                    'title' => $idea->title(),
                    'body' => $idea->body(),
                    'status' => $idea->status()->value,
                    'created_at' => $idea->createdAt()->format(\DATE_ATOM),
                    'edited_at' => $idea->editedAt()?->format(\DATE_ATOM),
                ];
            }
        }

        $after = null;

        while ([] !== $page = $repository->supportsAfter($member, self::MAX_BATCH, $after)) {
            foreach ($page as $support) {
                $after = $support->ideaId();
                $supports[] = [
                    'board' => $support->board(),
                    'idea_id' => $after,
                    'idea' => $repository->find($after)?->title(),
                    'active' => $support->isActive(),
                    'created_at' => $support->createdAt()->format(\DATE_ATOM),
                ];
            }
        }

        $after = null;

        while ([] !== $page = $repository->updatesBy($member, self::MAX_BATCH, $after)) {
            foreach ($page as $update) {
                $after = $update->id();
                $updates[] = [
                    'id' => $after,
                    'idea_id' => $update->ideaId(),
                    'idea' => $repository->find($update->ideaId())?->title(),
                    'from' => $update->from()?->value,
                    'to' => $update->to()?->value,
                    'text' => $update->text(),
                    'created_at' => $update->createdAt()->format(\DATE_ATOM),
                ];
            }
        }

        $after = null;

        while ([] !== $page = $repository->consultationsBy($member, self::MAX_BATCH, $after)) {
            foreach ($page as $consultation) {
                $after = $consultation->id();
                $consultations[] = [
                    'id' => $after,
                    'board' => $consultation->board(),
                    'question' => $consultation->question(),
                    'opened' => $consultation->openedBy() === $member,
                    'closed' => $consultation->closedBy() === $member,
                    'opened_at' => $consultation->openedAt()->format(\DATE_ATOM),
                    'closes_at' => $consultation->closesAt()?->format(\DATE_ATOM),
                    'closed_at' => $consultation->closedAt()?->format(\DATE_ATOM),
                ];
            }
        }

        return ['ideas' => $ideas, 'supports' => $supports, 'updates' => $updates, 'consultations' => $consultations];
    }

    /**
     * Forgets an erased member: their supports go, by batches, and the counts of the ideas are read again; their ideas,
     * updates, responses and consultations, open or closed, are given to the stand-in. Returns how many values changed
     * hands.
     */
    public function forgetMember(string $member): int
    {
        $member = Identifier::member($member);
        $now = $this->clock->now();

        while ([] !== $supports = $this->box->repository->supportsBy($member, self::FORGET_BATCH)) {
            $this->box->repository->removeSupports($supports);
            $ideaIds = [];

            foreach ($supports as $support) {
                $ideaIds[$support->ideaId()] = $support->ideaId();
            }

            foreach ($ideaIds as $ideaId) {
                $idea = $this->box->repository->find($ideaId);

                if ($idea instanceof Idea) {
                    $this->box->recount($idea, $now, $this->events);
                }
            }
        }

        return $this->box->repository->reassign($member, $this->standIn);
    }
}
