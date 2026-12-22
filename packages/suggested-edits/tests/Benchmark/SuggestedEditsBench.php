<?php

declare(strict_types=1);

namespace Phil\SuggestedEdits\Tests\Benchmark;

use DateTimeImmutable;
use Phil\Bench\Attribute\Groups;
use Phil\Bench\Attribute\Iterations;
use Phil\Bench\Attribute\Revs;
use Phil\SuggestedEdits\Contract\SuggestionPolicyInterface;
use Phil\SuggestedEdits\InMemorySuggestionStore;
use Phil\SuggestedEdits\SuggestedEdits;
use Phil\SuggestedEdits\Suggestion;
use Phil\SuggestedEdits\Target;
use Phil\TextDiff\Tokenizer;
use Symfony\Component\Clock\MockClock;

/**
 * The work a reviewer's request does: a suggestion of 50 changes on a text of about 60 KiB read against the unchanged
 * content, then against a content changed at 50 other places and merged, and the queue among 2 000 suggestions.
 */
#[Groups('suggested-edits')]
final readonly class SuggestedEditsBench
{
    private SuggestedEdits $edits;

    private string $base;

    private string $moved;

    public function __construct()
    {
        $words = [];

        for ($index = 0; $index < 7000; ++$index) {
            $words[] = 'word'.$index;
        }

        $proposed = $words;
        $moved = $words;

        for ($index = 0; $index < 50; ++$index) {
            $proposed[$index * 140 + 35] = 'suggested'.$index;
            $moved[$index * 140 + 105] = 'changed'.$index;
        }

        $this->base = implode(' ', $words);
        $this->moved = implode(' ', $moved);

        $store = new InMemorySuggestionStore();
        $store->save(new Suggestion('01A0000', Target::of('page:1'), 'alice', $this->base, implode(' ', $proposed), Tokenizer::Words, 'Fifty changes', new DateTimeImmutable('2026-12-04 10:00:00')));

        for ($index = 1; $index < 2000; ++$index) {
            $store->save(new Suggestion(\sprintf('01A%04d', $index), Target::of('page:'.$index), 0 === $index % 2 ? 'rita' : 'alice', 'a', 'b', Tokenizer::Words, 'Why', new DateTimeImmutable('2026-12-04 10:00:00')));
        }

        $policy = new class implements SuggestionPolicyInterface {
            public function maySuggest(string $member, Target $target): bool
            {
                return true;
            }

            public function mayReview(string $member, Suggestion $suggestion): bool
            {
                return 0 === (int) substr($suggestion->target->subject, 5) % 3;
            }
        };

        $this->edits = new SuggestedEdits($store, $policy, new MockClock('2026-12-04 10:00:00'));
    }

    #[Revs(5)]
    #[Iterations(3)]
    public function benchReviewOnTheUnchangedContent(): void
    {
        $this->edits->review('01A0000', $this->base);
    }

    #[Revs(5)]
    #[Iterations(3)]
    public function benchReviewAndMergeOnAMovedContent(): void
    {
        $this->edits->review('01A0000', $this->moved)->merged();
    }

    #[Revs(20)]
    #[Iterations(3)]
    public function benchQueueAmongTwoThousand(): void
    {
        $this->edits->queueOf('rita', 200);
    }
}
