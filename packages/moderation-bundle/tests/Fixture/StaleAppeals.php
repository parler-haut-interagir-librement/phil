<?php

declare(strict_types=1);

namespace Phil\ModerationBundle\Tests\Fixture;

use Override;
use Phil\ModerationBundle\Domain\Contract\AppealRepository;
use Phil\ModerationBundle\Domain\ValueObject\Appeal;
use Phil\ModerationBundle\Domain\ValueObject\MemberId;

/**
 * The appeals as a reviewer read them before another resolved one: `find()` gives the stale appeal, every write goes
 * to the store.
 */
final readonly class StaleAppeals implements AppealRepository
{
    public function __construct(
        private AppealRepository $store,
        private Appeal $stale,
    ) {
    }

    #[Override]
    public function add(Appeal $appeal): void
    {
        $this->store->add($appeal);
    }

    #[Override]
    public function resolve(Appeal $appeal): bool
    {
        return $this->store->resolve($appeal);
    }

    #[Override]
    public function find(string $id): ?Appeal
    {
        return $id === $this->stale->id ? $this->stale : $this->store->find($id);
    }

    #[Override]
    public function forDecision(string $decisionId): ?Appeal
    {
        return $this->store->forDecision($decisionId);
    }

    #[Override]
    public function open(int $limit, int $offset = 0, array $types = []): array
    {
        return $this->store->open($limit, $offset, $types);
    }

    #[Override]
    public function countOpen(array $types = []): int
    {
        return $this->store->countOpen($types);
    }

    #[Override]
    public function filedBy(MemberId $appellant): array
    {
        return $this->store->filedBy($appellant);
    }

    #[Override]
    public function erase(MemberId $appellant): int
    {
        return $this->store->erase($appellant);
    }

    #[Override]
    public function forgetReviewer(MemberId $reviewer): int
    {
        return $this->store->forgetReviewer($reviewer);
    }
}
