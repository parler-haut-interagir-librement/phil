<?php

declare(strict_types=1);

namespace Phil\SuggestedEdits\Tests\Unit\Fixture;

use Closure;
use Phil\SuggestedEdits\Contract\SuggestionStoreInterface;
use Phil\SuggestedEdits\InMemorySuggestionStore;
use Phil\SuggestedEdits\Suggestion;
use Phil\SuggestedEdits\Target;

/**
 * The in-memory store, counting the pages of waiting suggestions read and their limits, and letting another request
 * decide just before the next decision is written.
 */
final class CountingStore implements SuggestionStoreInterface
{
    /** @var list<array{int, ?string}> */
    public array $pages = [];

    /** @var ?Closure(InMemorySuggestionStore): void what another request decides just before the next decision is written */
    public ?Closure $beforeDecide = null;

    public function __construct(
        private readonly InMemorySuggestionStore $inner = new InMemorySuggestionStore(),
    ) {
    }

    public function find(string $id): ?Suggestion
    {
        return $this->inner->find($id);
    }

    public function save(Suggestion $suggestion): void
    {
        $this->inner->save($suggestion);
    }

    public function decide(Suggestion $decided): bool
    {
        if ($this->beforeDecide instanceof Closure) {
            ($this->beforeDecide)($this->inner);
            $this->beforeDecide = null;
        }

        return $this->inner->decide($decided);
    }

    public function remove(string $id): void
    {
        $this->inner->remove($id);
    }

    public function pendingFor(Target $target): array
    {
        return $this->inner->pendingFor($target);
    }

    public function countPendingFor(Target $target): int
    {
        return $this->inner->countPendingFor($target);
    }

    public function countPendingBy(string $author): int
    {
        return $this->inner->countPendingBy($author);
    }

    public function pending(int $limit, ?string $after = null): array
    {
        $this->pages[] = [$limit, $after];

        return $this->inner->pending($limit, $after);
    }

    public function involving(string $member): array
    {
        return $this->inner->involving($member);
    }
}
