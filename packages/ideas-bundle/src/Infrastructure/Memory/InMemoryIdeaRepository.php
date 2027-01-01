<?php

declare(strict_types=1);

namespace Phil\IdeasBundle\Infrastructure\Memory;

use DateTimeImmutable;
use Override;
use Phil\IdeasBundle\Domain\Contract\IdeaRepositoryInterface;
use Phil\IdeasBundle\Domain\Enum\IdeaSort;
use Phil\IdeasBundle\Domain\Enum\IdeaStatus;
use Phil\IdeasBundle\Domain\Model\Consultation;
use Phil\IdeasBundle\Domain\Model\Idea;
use Phil\IdeasBundle\Domain\Model\IdeaUpdate;
use Phil\IdeasBundle\Domain\Model\Support;
use Phil\IdeasBundle\Domain\ValueObject\ConsultationResult;

/**
 * The ideas in memory, for tests and short-lived processes: nothing outlives the object, and the listings sort what
 * they hold. Not for a worker serving several requests.
 */
final class InMemoryIdeaRepository implements IdeaRepositoryInterface
{
    /** @var array<string, Idea> */
    private array $ideas = [];

    /** @var array<string, Support> by idea and member */
    private array $supports = [];

    /** @var array<string, IdeaUpdate> */
    private array $updates = [];

    /** @var array<string, Consultation> */
    private array $consultations = [];

    #[Override]
    public function find(string $id): ?Idea
    {
        return $this->ideas[$id] ?? null;
    }

    #[Override]
    public function save(Idea $idea): void
    {
        $this->ideas[$idea->id()] = $idea;
    }

    #[Override]
    public function change(string $id, callable $change): ?Idea
    {
        $idea = $this->find($id);

        if ($idea instanceof Idea) {
            $change($idea);
        }

        return $idea;
    }

    #[Override]
    public function remove(Idea $idea): void
    {
        $id = $idea->id();
        unset($this->ideas[$id]);
        $this->supports = array_filter($this->supports, static fn (Support $support): bool => $support->ideaId() !== $id);
        $this->updates = array_filter($this->updates, static fn (IdeaUpdate $update): bool => $update->ideaId() !== $id);
    }

    #[Override]
    public function list(string $board, IdeaSort $sort, ?array $statuses, int $limit, int $offset): array
    {
        $kept = null === $statuses ? null : array_map(static fn (IdeaStatus $status): string => $status->value, $statuses);
        $ideas = array_filter(
            $this->ideas,
            static fn (Idea $idea): bool => $idea->board() === $board && null === $idea->mergedInto() && (null === $kept || \in_array($idea->status()->value, $kept, true)),
        );
        usort($ideas, static fn (Idea $a, Idea $b): int => match ($sort) {
            IdeaSort::Hot => [$b->hotKey(), $b->createdAt(), $b->id()] <=> [$a->hotKey(), $a->createdAt(), $a->id()],
            IdeaSort::Top => [$b->supports(), $b->createdAt(), $b->id()] <=> [$a->supports(), $a->createdAt(), $a->id()],
            IdeaSort::New => [$b->createdAt(), $b->id()] <=> [$a->createdAt(), $a->id()],
            IdeaSort::Active => [$b->lastActivityAt(), $b->createdAt(), $b->id()] <=> [$a->lastActivityAt(), $a->createdAt(), $a->id()],
        });

        return \array_slice($ideas, $offset, $limit);
    }

    #[Override]
    public function awaitingResponse(string $board, int $limit, int $offset): array
    {
        $ideas = array_filter($this->ideas, static fn (Idea $idea): bool => $idea->board() === $board && null === $idea->mergedInto() && $idea->isAwaitingResponse());
        usort($ideas, static fn (Idea $a, Idea $b): int => [$a->thresholdReachedAt(), $a->id()] <=> [$b->thresholdReachedAt(), $b->id()]);

        return \array_slice($ideas, $offset, $limit);
    }

    #[Override]
    public function staleKeys(int $limit): array
    {
        $ideas = array_filter($this->ideas, static fn (Idea $idea): bool => $idea->keyRefreshedAt() < $idea->keyRefreshUntil());
        usort($ideas, static fn (Idea $a, Idea $b): int => [$a->keyRefreshedAt(), $a->id()] <=> [$b->keyRefreshedAt(), $b->id()]);

        return \array_slice($ideas, 0, $limit);
    }

    #[Override]
    public function countMergedInto(string $ideaId): int
    {
        return \count(array_filter($this->ideas, static fn (Idea $idea): bool => $idea->mergedInto() === $ideaId));
    }

    #[Override]
    public function retarget(string $fromIdeaId, string $toIdeaId): int
    {
        $moved = 0;

        foreach ($this->ideas as $idea) {
            if ($idea->mergedInto() === $fromIdeaId) {
                $idea->mergeInto($toIdeaId, $idea->lastActivityAt());
                ++$moved;
            }
        }

        return $moved;
    }

    #[Override]
    public function support(string $ideaId, string $member): ?Support
    {
        return $this->supports[$this->key($ideaId, $member)] ?? null;
    }

    #[Override]
    public function saveSupport(Support $support): bool
    {
        $key = $this->key($support->ideaId(), $support->member());

        if (isset($this->supports[$key])) {
            return false;
        }

        $this->supports[$key] = $support;

        return true;
    }

    #[Override]
    public function removeSupport(Support $support): void
    {
        unset($this->supports[$this->key($support->ideaId(), $support->member())]);
    }

    #[Override]
    public function countSupports(string $ideaId): int
    {
        return \count(array_filter($this->supports, static fn (Support $support): bool => $support->ideaId() === $ideaId));
    }

    #[Override]
    public function countActiveSupportsBy(string $member, string $board): int
    {
        return \count(array_filter($this->supports, static fn (Support $support): bool => $support->member() === $member && $support->board() === $board && $support->isActive()));
    }

    #[Override]
    public function activateSupports(string $ideaId, bool $active): int
    {
        $changed = 0;

        foreach ($this->supports as $support) {
            if ($support->ideaId() === $ideaId && $support->isActive() !== $active) {
                $support->activate($active);
                ++$changed;
            }
        }

        return $changed;
    }

    #[Override]
    public function moveSupports(string $fromIdeaId, string $toIdeaId, string $toAuthor, bool $active): int
    {
        $moved = 0;

        foreach ($this->supports as $key => $support) {
            if ($support->ideaId() !== $fromIdeaId) {
                continue;
            }

            unset($this->supports[$key]);

            if ($support->member() === $toAuthor || $this->support($toIdeaId, $support->member()) instanceof Support) {
                continue;
            }

            $this->saveSupport(new Support($toIdeaId, $support->board(), $support->member(), $support->createdAt(), $active));
            ++$moved;
        }

        return $moved;
    }

    #[Override]
    public function supportedAmong(string $member, array $ideaIds): array
    {
        return array_values(array_filter($ideaIds, fn (string $ideaId): bool => $this->support($ideaId, $member) instanceof Support));
    }

    #[Override]
    public function supportsBy(string $member, int $limit): array
    {
        $supports = array_filter($this->supports, static fn (Support $support): bool => $support->member() === $member);
        usort($supports, static fn (Support $a, Support $b): int => [$a->createdAt(), $a->ideaId()] <=> [$b->createdAt(), $b->ideaId()]);

        return \array_slice($supports, 0, $limit);
    }

    #[Override]
    public function ideasBy(string $author, int $limit, ?string $after = null): array
    {
        $ideas = array_filter($this->ideas, static fn (Idea $idea): bool => $idea->author() === $author && $idea->id() > ($after ?? ''));
        usort($ideas, static fn (Idea $a, Idea $b): int => $a->id() <=> $b->id());

        return \array_slice($ideas, 0, $limit);
    }

    #[Override]
    public function supportsAfter(string $member, int $limit, ?string $after = null): array
    {
        $supports = array_filter($this->supports, static fn (Support $support): bool => $support->member() === $member && $support->ideaId() > ($after ?? ''));
        usort($supports, static fn (Support $a, Support $b): int => $a->ideaId() <=> $b->ideaId());

        return \array_slice($supports, 0, $limit);
    }

    #[Override]
    public function updatesBy(string $author, int $limit, ?string $after = null): array
    {
        $updates = array_filter($this->updates, static fn (IdeaUpdate $update): bool => $update->author() === $author && $update->id() > ($after ?? ''));
        usort($updates, static fn (IdeaUpdate $a, IdeaUpdate $b): int => $a->id() <=> $b->id());

        return \array_slice($updates, 0, $limit);
    }

    #[Override]
    public function consultationsBy(string $member, int $limit, ?string $after = null): array
    {
        $consultations = array_filter($this->consultations, static fn (Consultation $consultation): bool => \in_array($member, [$consultation->openedBy(), $consultation->closedBy()], true) && $consultation->id() > ($after ?? ''));
        usort($consultations, static fn (Consultation $a, Consultation $b): int => $a->id() <=> $b->id());

        return \array_slice($consultations, 0, $limit);
    }

    #[Override]
    public function removeSupports(array $supports): void
    {
        foreach ($supports as $support) {
            $this->removeSupport($support);
        }
    }

    #[Override]
    public function saveUpdate(IdeaUpdate $update): void
    {
        $this->updates[$update->id()] = $update;
    }

    #[Override]
    public function updatesOf(string $ideaId, int $limit, int $offset): array
    {
        $updates = array_filter($this->updates, static fn (IdeaUpdate $update): bool => $update->ideaId() === $ideaId);
        usort($updates, static fn (IdeaUpdate $a, IdeaUpdate $b): int => [$a->createdAt(), $a->id()] <=> [$b->createdAt(), $b->id()]);

        return \array_slice($updates, $offset, $limit);
    }

    #[Override]
    public function findConsultation(string $id): ?Consultation
    {
        return $this->consultations[$id] ?? null;
    }

    #[Override]
    public function saveConsultation(Consultation $consultation): void
    {
        $this->consultations[$consultation->id()] = $consultation;
    }

    #[Override]
    public function closeConsultation(string $id, ConsultationResult $result, ?string $closedBy, DateTimeImmutable $at): bool
    {
        return $this->findConsultation($id)?->close($result, $closedBy, $at) ?? false;
    }

    #[Override]
    public function openConsultations(string $board, int $limit): array
    {
        $consultations = array_filter($this->consultations, static fn (Consultation $consultation): bool => $consultation->board() === $board && $consultation->isOpen());
        usort($consultations, static fn (Consultation $a, Consultation $b): int => [$a->openedAt(), $a->id()] <=> [$b->openedAt(), $b->id()]);

        return \array_slice($consultations, 0, $limit);
    }

    #[Override]
    public function dueConsultations(DateTimeImmutable $now, int $limit): array
    {
        $consultations = array_filter($this->consultations, static fn (Consultation $consultation): bool => $consultation->isOpen() && $consultation->closesAt() instanceof DateTimeImmutable && $consultation->closesAt() <= $now);
        usort($consultations, static fn (Consultation $a, Consultation $b): int => [$a->closesAt(), $a->id()] <=> [$b->closesAt(), $b->id()]);

        return \array_slice($consultations, 0, $limit);
    }

    #[Override]
    public function reassign(string $member, string $replacement): int
    {
        $changed = 0;

        foreach ([...array_values($this->ideas), ...array_values($this->updates), ...array_values($this->consultations)] as $row) {
            $changed += $row->forget($member, $replacement);
        }

        return $changed;
    }

    private function key(string $ideaId, string $member): string
    {
        return $ideaId."\0".$member;
    }
}
