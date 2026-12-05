<?php

declare(strict_types=1);

namespace Phil\SuggestedEdits;

use Phil\SuggestedEdits\Contract\SuggestionStoreInterface;

/**
 * The suggestions in memory, for tests and scripts.
 */
final class InMemorySuggestionStore implements SuggestionStoreInterface
{
    /** @var array<string, Suggestion> the suggestions by identifier */
    private array $suggestions = [];

    public function find(string $id): ?Suggestion
    {
        return $this->suggestions[$id] ?? null;
    }

    public function save(Suggestion $suggestion): void
    {
        $this->suggestions[$suggestion->id] = $suggestion;
    }

    public function decide(Suggestion $decided): bool
    {
        if (true !== ($this->suggestions[$decided->id] ?? null)?->isPending()) {
            return false;
        }

        $this->suggestions[$decided->id] = $decided;

        return true;
    }

    public function remove(string $id): void
    {
        unset($this->suggestions[$id]);
    }

    public function pendingFor(Target $target): array
    {
        return array_values(array_filter($this->sorted(), static fn (Suggestion $suggestion): bool => $suggestion->isPending() && $suggestion->target->equals($target)));
    }

    public function countPendingFor(Target $target): int
    {
        return \count($this->pendingFor($target));
    }

    public function countPendingBy(string $author): int
    {
        return \count(array_filter($this->suggestions, static fn (Suggestion $suggestion): bool => $suggestion->isPending() && $author === $suggestion->author));
    }

    public function pending(int $limit, ?string $after = null): array
    {
        $page = [];

        foreach ($this->sorted() as $suggestion) {
            if ($suggestion->isPending() && (null === $after || strcmp($suggestion->id, $after) > 0)) {
                $page[] = $suggestion;

                if (\count($page) === $limit) {
                    break;
                }
            }
        }

        return $page;
    }

    public function involving(string $member): array
    {
        return array_values(array_filter($this->sorted(), static fn (Suggestion $suggestion): bool => $member === $suggestion->author || $member === $suggestion->reviewer));
    }

    /**
     * The suggestions by identifier, compared as strings.
     *
     * @return list<Suggestion>
     */
    private function sorted(): array
    {
        $sorted = $this->suggestions;
        usort($sorted, static fn (Suggestion $one, Suggestion $other): int => strcmp($one->id, $other->id));

        return $sorted;
    }
}
