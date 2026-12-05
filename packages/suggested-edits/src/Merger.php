<?php

declare(strict_types=1);

namespace Phil\SuggestedEdits;

use Phil\TextDiff\ChangeKind;
use Phil\TextDiff\Exception\InvalidText;
use Phil\TextDiff\Operation;
use Phil\TextDiff\OperationKind;
use Phil\TextDiff\TextDiff;
use Phil\TextDiff\Tokenizer;

/**
 * The three-way merge of a review: the base the author saw is compared with the text they propose and with the current
 * text, token by token, and each change of the suggestion is placed in the current text when the content left its
 * place alone.
 *
 * A change of the suggestion applies when it shares no token of the base with a change of the content and, when either
 * is an insertion, does not touch it, edge included: an insertion right before or after a change made since would be
 * placed by a guess. Two replacements side by side apply. A change the content already made the same way is stale too.
 * The place in the current text is read from the tokens both kept. When the base is the current text, the second
 * comparison is spared.
 */
final readonly class Merger
{
    private TextDiff $diff;

    public function __construct(int $maxEdits = Limits::DEFAULT_EDITS)
    {
        $this->diff = new TextDiff($maxEdits);
    }

    /**
     * Every change from the base to the proposed text, each placed in the current text when it still applies.
     *
     * @return list<SuggestedChange>
     *
     * @throws InvalidText when a text is not valid UTF-8
     */
    public function changes(string $base, string $proposed, string $current, Tokenizer $tokenizer = Tokenizer::Words): array
    {
        $proposal = $this->diff->compare($base, $proposed, $tokenizer)->operations;
        $suggested = $this->hunks($proposal);

        if ($base === $current) {
            $kept = $this->baseTokens($proposal);
            $map = array_keys($kept);
            $count = \count($kept);
            $made = [];
        } else {
            $content = $this->diff->compare($base, $current, $tokenizer)->operations;
            [$map, $kept, $count] = $this->follow($content);
            $made = $this->hunks($content);
        }
        $characters = [0];
        $bytes = [0];

        foreach ($kept as $index => $token) {
            $characters[$index + 1] = $characters[$index] + mb_strlen($token, 'UTF-8');
            $bytes[$index + 1] = $bytes[$index] + \strlen($token);
        }

        $changes = [];
        $next = 0;

        foreach ($suggested as $index => [$start, $end, $old, $new]) {
            while (isset($made[$next]) && $made[$next][1] < $start) {
                ++$next;
            }

            $kind = '' === $old ? ChangeKind::Insertion : ('' === $new ? ChangeKind::Deletion : ChangeKind::Replacement);

            if ($this->conflicts($start, $end, $made, $next)) {
                $changes[] = new SuggestedChange($index, $kind, $old, $new, false);

                continue;
            }

            $from = $start === $count ? \count($kept) : $map[$start];
            $to = $start === $end ? $from : $map[$end - 1] + 1;
            $changes[] = new SuggestedChange($index, $kind, $old, $new, true, $characters[$from], $characters[$to], $bytes[$from], $bytes[$to]);
        }

        return $changes;
    }

    /**
     * Whether the change of the base from `$start` to `$end` meets a change of the content, from the first that does not
     * end before it.
     *
     * @param list<array{int, int, string, string}> $made
     */
    private function conflicts(int $start, int $end, array $made, int $next): bool
    {
        for ($index = $next; isset($made[$index]) && $made[$index][0] <= $end; ++$index) {
            [$madeStart, $madeEnd] = $made[$index];

            if ($start === $end || $madeStart === $madeEnd ? max($start, $madeStart) <= min($end, $madeEnd) : $start < $madeEnd && $madeStart < $end) {
                return true;
            }
        }

        return false;
    }

    /**
     * The changes of a comparison, each as the tokens of the base it replaces, from `$start` included to `$end`
     * excluded, the text it removes and the text it puts in.
     *
     * @param list<Operation> $operations
     *
     * @return list<array{int, int, string, string}>
     */
    private function hunks(array $operations): array
    {
        $hunks = [];
        $position = 0;
        $start = null;
        $old = '';

        foreach ($operations as $operation) {
            $length = \count($operation->tokens);

            if (OperationKind::Equal === $operation->kind) {
                $start = null;
                $position += $length;
            } elseif (OperationKind::Delete === $operation->kind) {
                $start = $position;
                $old = $operation->text();
                $position += $length;
                $hunks[] = [$start, $position, $old, ''];
            } elseif (null === $start) {
                $hunks[] = [$position, $position, '', $operation->text()];
            } else {
                // The insertion that follows a deletion replaces it.
                array_pop($hunks);
                $hunks[] = [$start, $position, $old, $operation->text()];
            }
        }

        return $hunks;
    }

    /**
     * Where each token of the base the content kept now stands among the current tokens, the current tokens, and how
     * many tokens the base holds.
     *
     * @param list<Operation> $operations
     *
     * @return array{array<int, int>, list<string>, int}
     */
    private function follow(array $operations): array
    {
        $map = [];
        $current = [];
        $base = 0;

        foreach ($operations as $operation) {
            if (OperationKind::Delete === $operation->kind) {
                $base += \count($operation->tokens);

                continue;
            }

            foreach ($operation->tokens as $token) {
                if (OperationKind::Equal === $operation->kind) {
                    $map[$base++] = \count($current);
                }

                $current[] = $token;
            }
        }

        return [$map, $current, $base];
    }

    /**
     * The tokens of the base.
     *
     * @param list<Operation> $operations
     *
     * @return list<string>
     */
    private function baseTokens(array $operations): array
    {
        $tokens = [];

        foreach ($operations as $operation) {
            if (OperationKind::Insert !== $operation->kind) {
                array_push($tokens, ...$operation->tokens);
            }
        }

        return $tokens;
    }
}
