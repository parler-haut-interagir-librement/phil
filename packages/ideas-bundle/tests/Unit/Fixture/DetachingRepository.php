<?php

declare(strict_types=1);

namespace Phil\IdeasBundle\Tests\Unit\Fixture;

use Closure;
use DateTimeImmutable;
use Override;
use Phil\IdeasBundle\Domain\Contract\IdeaRepositoryInterface;
use Phil\IdeasBundle\Domain\Enum\IdeaSort;
use Phil\IdeasBundle\Domain\Model\Consultation;
use Phil\IdeasBundle\Domain\Model\Idea;
use Phil\IdeasBundle\Domain\Model\IdeaUpdate;
use Phil\IdeasBundle\Domain\Model\Support;
use Phil\IdeasBundle\Domain\ValueObject\ConsultationResult;

/**
 * A store that keeps what was saved, as a database does: what it hands out and what it takes in are copies, so a
 * change that is not saved is lost. It records the name of each method called.
 */
final class DetachingRepository implements IdeaRepositoryInterface
{
    /** What another request writes just before a support is added: the read before it saw none of it. */
    public ?Closure $beforeSaveSupport = null;

    /** What another request writes just after a support is added, before it is counted. */
    public ?Closure $afterSaveSupport = null;

    /** What another request writes just before an idea is locked. */
    public ?Closure $beforeChange = null;

    /** @var list<string> */
    private array $calls = [];

    public function __construct(private readonly IdeaRepositoryInterface $inner)
    {
    }

    /**
     * The names of the methods called, in order, then forgets them.
     *
     * @phpstan-impure
     *
     * @return list<string>
     */
    public function calls(): array
    {
        $calls = $this->calls;
        $this->calls = [];

        return $calls;
    }

    #[Override]
    public function find(string $id): ?Idea
    {
        $this->calls[] = __FUNCTION__;

        return $this->one($this->inner->find($id));
    }

    #[Override]
    public function save(Idea $idea): void
    {
        $this->calls[] = __FUNCTION__;
        $this->inner->save(clone $idea);
    }

    #[Override]
    public function change(string $id, callable $change): ?Idea
    {
        $this->calls[] = __FUNCTION__;

        if ($this->beforeChange instanceof Closure) {
            ($this->beforeChange)();
        }

        return $this->one($this->inner->change($id, $change));
    }

    #[Override]
    public function remove(Idea $idea): void
    {
        $this->calls[] = __FUNCTION__;
        $this->inner->remove(clone $idea);
    }

    #[Override]
    public function list(string $board, IdeaSort $sort, ?array $statuses, int $limit, int $offset): array
    {
        $this->calls[] = __FUNCTION__;

        return $this->many($this->inner->list($board, $sort, $statuses, $limit, $offset));
    }

    #[Override]
    public function awaitingResponse(string $board, int $limit, int $offset): array
    {
        $this->calls[] = __FUNCTION__;

        return $this->many($this->inner->awaitingResponse($board, $limit, $offset));
    }

    #[Override]
    public function staleKeys(int $limit): array
    {
        $this->calls[] = __FUNCTION__;

        return $this->many($this->inner->staleKeys($limit));
    }

    #[Override]
    public function countMergedInto(string $ideaId): int
    {
        $this->calls[] = __FUNCTION__;

        return $this->inner->countMergedInto($ideaId);
    }

    #[Override]
    public function retarget(string $fromIdeaId, string $toIdeaId): int
    {
        $this->calls[] = __FUNCTION__;

        return $this->inner->retarget($fromIdeaId, $toIdeaId);
    }

    #[Override]
    public function support(string $ideaId, string $member): ?Support
    {
        $this->calls[] = __FUNCTION__;

        return $this->one($this->inner->support($ideaId, $member));
    }

    #[Override]
    public function saveSupport(Support $support): bool
    {
        $this->calls[] = __FUNCTION__;

        if ($this->beforeSaveSupport instanceof Closure) {
            ($this->beforeSaveSupport)($support);
        }

        $saved = $this->inner->saveSupport(clone $support);

        if ($this->afterSaveSupport instanceof Closure) {
            ($this->afterSaveSupport)($support);
        }

        return $saved;
    }

    #[Override]
    public function removeSupport(Support $support): void
    {
        $this->calls[] = __FUNCTION__;
        $this->inner->removeSupport(clone $support);
    }

    #[Override]
    public function countSupports(string $ideaId): int
    {
        $this->calls[] = __FUNCTION__;

        return $this->inner->countSupports($ideaId);
    }

    #[Override]
    public function countActiveSupportsBy(string $member, string $board): int
    {
        $this->calls[] = __FUNCTION__;

        return $this->inner->countActiveSupportsBy($member, $board);
    }

    #[Override]
    public function activateSupports(string $ideaId, bool $active): int
    {
        $this->calls[] = __FUNCTION__;

        return $this->inner->activateSupports($ideaId, $active);
    }

    #[Override]
    public function moveSupports(string $fromIdeaId, string $toIdeaId, string $toAuthor, bool $active): int
    {
        $this->calls[] = __FUNCTION__;

        return $this->inner->moveSupports($fromIdeaId, $toIdeaId, $toAuthor, $active);
    }

    #[Override]
    public function supportedAmong(string $member, array $ideaIds): array
    {
        $this->calls[] = __FUNCTION__;

        return $this->inner->supportedAmong($member, $ideaIds);
    }

    #[Override]
    public function supportsBy(string $member, int $limit): array
    {
        $this->calls[] = __FUNCTION__;

        return $this->many($this->inner->supportsBy($member, $limit));
    }

    #[Override]
    public function ideasBy(string $author, int $limit, ?string $after = null): array
    {
        $this->calls[] = __FUNCTION__;

        return $this->many($this->inner->ideasBy($author, $limit, $after));
    }

    #[Override]
    public function supportsAfter(string $member, int $limit, ?string $after = null): array
    {
        $this->calls[] = __FUNCTION__;

        return $this->many($this->inner->supportsAfter($member, $limit, $after));
    }

    #[Override]
    public function updatesBy(string $author, int $limit, ?string $after = null): array
    {
        $this->calls[] = __FUNCTION__;

        return $this->many($this->inner->updatesBy($author, $limit, $after));
    }

    #[Override]
    public function consultationsBy(string $member, int $limit, ?string $after = null): array
    {
        $this->calls[] = __FUNCTION__;

        return $this->many($this->inner->consultationsBy($member, $limit, $after));
    }

    #[Override]
    public function removeSupports(array $supports): void
    {
        $this->calls[] = __FUNCTION__;
        $this->inner->removeSupports($this->many($supports));
    }

    #[Override]
    public function saveUpdate(IdeaUpdate $update): void
    {
        $this->calls[] = __FUNCTION__;
        $this->inner->saveUpdate(clone $update);
    }

    #[Override]
    public function updatesOf(string $ideaId, int $limit, int $offset): array
    {
        $this->calls[] = __FUNCTION__;

        return $this->many($this->inner->updatesOf($ideaId, $limit, $offset));
    }

    #[Override]
    public function findConsultation(string $id): ?Consultation
    {
        $this->calls[] = __FUNCTION__;

        return $this->one($this->inner->findConsultation($id));
    }

    #[Override]
    public function saveConsultation(Consultation $consultation): void
    {
        $this->calls[] = __FUNCTION__;
        $this->inner->saveConsultation(clone $consultation);
    }

    #[Override]
    public function closeConsultation(string $id, ConsultationResult $result, ?string $closedBy, DateTimeImmutable $at): bool
    {
        $this->calls[] = __FUNCTION__;

        return $this->inner->closeConsultation($id, $result, $closedBy, $at);
    }

    #[Override]
    public function openConsultations(string $board, int $limit): array
    {
        $this->calls[] = __FUNCTION__;

        return $this->many($this->inner->openConsultations($board, $limit));
    }

    #[Override]
    public function dueConsultations(DateTimeImmutable $now, int $limit): array
    {
        $this->calls[] = __FUNCTION__;

        return $this->many($this->inner->dueConsultations($now, $limit));
    }

    #[Override]
    public function reassign(string $member, string $replacement): int
    {
        $this->calls[] = __FUNCTION__;

        return $this->inner->reassign($member, $replacement);
    }

    /**
     * @template T of object
     *
     * @param T|null $value
     *
     * @return T|null
     */
    private function one(?object $value): ?object
    {
        return null === $value ? null : clone $value;
    }

    /**
     * @template T of object
     *
     * @param list<T> $values
     *
     * @return list<T>
     */
    private function many(array $values): array
    {
        return array_map(static fn (object $value): object => clone $value, $values);
    }
}
