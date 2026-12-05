<?php

declare(strict_types=1);

namespace Phil\SuggestedEdits;

use Phil\SuggestedEdits\Exception\ChangeNotApplicable;
use Phil\SuggestedEdits\Exception\InvalidSuggestion;

/**
 * A suggestion read against the content as it is now: each of its changes, whether it still applies, and the text the
 * content becomes with the changes a reviewer keeps.
 */
final readonly class Review
{
    /**
     * @param list<SuggestedChange> $changes
     */
    public function __construct(
        public Suggestion $suggestion,
        public string $current,
        public array $changes,
    ) {
    }

    /**
     * Whether the content changed since the author saw it.
     */
    public function isOutdated(): bool
    {
        return $this->current !== $this->suggestion->base;
    }

    /**
     * Whether a change no longer applies: the suggestion can only be accepted in part.
     */
    public function isStale(): bool
    {
        return [] !== $this->stale();
    }

    /**
     * @return list<SuggestedChange>
     */
    public function applicable(): array
    {
        return array_values(array_filter($this->changes, static fn (SuggestedChange $change): bool => $change->applicable));
    }

    /**
     * @return list<SuggestedChange>
     */
    public function stale(): array
    {
        return array_values(array_filter($this->changes, static fn (SuggestedChange $change): bool => !$change->applicable));
    }

    /**
     * The current text with these changes made, every change when null.
     *
     * @param ?list<int> $indexes
     *
     * @throws InvalidSuggestion   when the list is empty, repeats an index or names a change the suggestion lacks
     * @throws ChangeNotApplicable when a change named, or any change when none is named, no longer applies
     */
    public function merged(?array $indexes = null): string
    {
        $merged = '';
        $cursor = 0;

        // chosen() gives applicable changes only, whose offsets are never null.
        foreach ($this->chosen($indexes) as $change) {
            $merged .= substr($this->current, $cursor, ($change->byteStart ?? 0) - $cursor).$change->new;
            $cursor = $change->byteEnd ?? 0;
        }

        return $merged.substr($this->current, $cursor);
    }

    /**
     * The changes kept, in their order in the text.
     *
     * @param ?list<int> $indexes
     *
     * @return list<SuggestedChange>
     *
     * @throws InvalidSuggestion   when the list is empty, repeats an index or names a change the suggestion lacks
     * @throws ChangeNotApplicable when a change kept no longer applies
     */
    public function chosen(?array $indexes = null): array
    {
        if (null === $indexes) {
            $chosen = $this->changes;
        } else {
            if ([] === $indexes || \count(array_unique($indexes)) !== \count($indexes)) {
                throw InvalidSuggestion::because('the changes kept are listed once each, at least one');
            }

            sort($indexes);
            $chosen = [];

            foreach ($indexes as $index) {
                $chosen[] = $this->changes[$index] ?? throw InvalidSuggestion::because(\sprintf('the suggestion has no change %d', $index));
            }
        }

        $stale = [];

        foreach ($chosen as $change) {
            if (!$change->applicable) {
                $stale[] = $change->index;
            }
        }

        if ([] !== $stale) {
            throw new ChangeNotApplicable($stale);
        }

        return $chosen;
    }
}
