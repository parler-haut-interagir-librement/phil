<?php

declare(strict_types=1);

namespace Phil\TextDiff;

use Closure;

/**
 * Eugene W. Myers' O(ND) difference algorithm (1986) over two lists of tokens: the shortest script of deletions and
 * insertions, found by following the furthest-reaching path on each diagonal for 0, 1, 2… edits, then walking back
 * through the saved frontiers.
 *
 * The tokens both lists start and end with are set aside first; the search then runs on what is left, and stops at
 * `$maxEdits`: past that bound, what is left is given as deleted then inserted whole, which is what a reader makes of a
 * text rewritten from end to end anyway, and keeps time and memory bounded.
 *
 * @internal
 */
final readonly class Myers
{
    public function __construct(
        private int $maxEdits,
    ) {
    }

    /**
     * Tokens are matched by `$key` when one is given, by their text otherwise; each operation keeps the tokens as each
     * text writes them.
     *
     * @param list<string>                   $old
     * @param list<string>                   $new
     * @param (Closure(string): string)|null $key
     *
     * @return list<Operation>
     */
    public function diff(array $old, array $new, ?Closure $key = null): array
    {
        $runs = $key instanceof Closure
            ? $this->respelled($this->runs(array_map($key, $old), array_map($key, $new)), $old, $new)
            : array_map(static fn (array $run): array => [$run[0], $run[1], $run[1]], $this->runs($old, $new));

        return $this->group($this->spaces($this->group($runs)));
    }

    /**
     * The tokens both lists keep, each old position paired with its new one, in order. White space kept between two
     * changes stays paired here: a merge must not see a change where neither side made one.
     *
     * @param list<string> $old
     * @param list<string> $new
     *
     * @return array<int, int>
     */
    public function matches(array $old, array $new): array
    {
        $matches = [];
        $oldPosition = 0;
        $newPosition = 0;

        foreach ($this->runs($old, $new) as [$kind, $tokens]) {
            $length = \count($tokens);

            if (OperationKind::Equal === $kind) {
                for ($offset = 0; $offset < $length; ++$offset) {
                    $matches[$oldPosition + $offset] = $newPosition + $offset;
                }
            }

            if (OperationKind::Insert !== $kind) {
                $oldPosition += $length;
            }

            if (OperationKind::Delete !== $kind) {
                $newPosition += $length;
            }
        }

        return $matches;
    }

    /**
     * @param list<string> $old
     * @param list<string> $new
     *
     * @return list<array{OperationKind, list<string>}>
     */
    private function runs(array $old, array $new): array
    {
        $start = 0;
        $end = min(\count($old), \count($new));

        while ($start < $end && $old[$start] === $new[$start]) {
            ++$start;
        }

        $tail = 0;

        while ($tail < $end - $start && $old[\count($old) - 1 - $tail] === $new[\count($new) - 1 - $tail]) {
            ++$tail;
        }

        // The common start and end stay whole runs: cut into single tokens, they made two texts alike cost as much as
        // their length in arrays built and gathered again (26 ms for two identical texts of 60 KiB).
        return [
            [OperationKind::Equal, \array_slice($old, 0, $start)],
            ...$this->search(\array_slice($old, $start, \count($old) - $start - $tail), \array_slice($new, $start, \count($new) - $start - $tail)),
            [OperationKind::Equal, \array_slice($old, \count($old) - $tail)],
        ];
    }

    /**
     * @param list<string> $old
     * @param list<string> $new
     *
     * @return list<array{OperationKind, list<string>}>
     */
    private function search(array $old, array $new): array
    {
        $n = \count($old);
        $m = \count($new);
        $frontier = [1 => 0];
        $trace = [];

        for ($d = 0; $d <= $this->maxEdits; ++$d) {
            $trace[] = $frontier;

            for ($k = -$d; $k <= $d; $k += 2) {
                $x = $this->start($frontier, $k, $d);
                $y = $x - $k;

                while ($x < $n && $y < $m && $old[$x] === $new[$y]) {
                    ++$x;
                    ++$y;
                }

                $frontier[$k] = $x;

                if ($x >= $n && $y >= $m) {
                    return $this->walkBack($trace, $old, $new);
                }
            }
        }

        return [[OperationKind::Delete, $old], [OperationKind::Insert, $new]];
    }

    /**
     * Where the path on diagonal `$k` starts with `$d` edits: below the end of the path on `$k + 1`, or right of the
     * end of the path on `$k - 1`.
     *
     * @param array<int, int> $frontier
     */
    private function start(array $frontier, int $k, int $d): int
    {
        return $this->down($frontier, $k, $d) ? $frontier[$k + 1] : $frontier[$k - 1] + 1;
    }

    /**
     * Whether the path to diagonal `$k` comes down from diagonal `$k + 1`, an insertion, rather than across from
     * `$k - 1`, a deletion.
     *
     * @param array<int, int> $frontier
     */
    private function down(array $frontier, int $k, int $d): bool
    {
        return $k === -$d || ($k !== $d && $frontier[$k - 1] < $frontier[$k + 1]);
    }

    /**
     * @param list<array<int, int>> $trace
     * @param list<string>          $old
     * @param list<string>          $new
     *
     * @return list<array{OperationKind, list<string>}>
     */
    private function walkBack(array $trace, array $old, array $new): array
    {
        $x = \count($old);
        $y = \count($new);
        $edits = [];

        for ($d = \count($trace) - 1; $d > 0; --$d) {
            $frontier = $trace[$d];
            $k = $x - $y;
            $previous = $this->down($frontier, $k, $d) ? $k + 1 : $k - 1;
            $previousX = $frontier[$previous];

            while ($x > $previousX && $y > $previousX - $previous) {
                $edits[] = [OperationKind::Equal, [$old[--$x]]];
                --$y;
            }

            $edits[] = $x === $previousX ? [OperationKind::Insert, [$new[--$y]]] : [OperationKind::Delete, [$old[--$x]]];
        }

        return array_reverse($edits);
    }

    /**
     * Runs of comparison keys given back as the tokens they stand for: old tokens for what is deleted, new tokens for
     * what is inserted, both for what is kept.
     *
     * @param list<array{OperationKind, list<string>}> $runs
     * @param list<string>                             $old
     * @param list<string>                             $new
     *
     * @return list<array{OperationKind, list<string>, list<string>}>
     */
    private function respelled(array $runs, array $old, array $new): array
    {
        $respelled = [];
        $oldPosition = 0;
        $newPosition = 0;

        foreach ($runs as [$kind, $keys]) {
            $fromOld = OperationKind::Insert === $kind ? 0 : \count($keys);
            $fromNew = OperationKind::Delete === $kind ? 0 : \count($keys);
            $oldTokens = \array_slice($old, $oldPosition, $fromOld);
            $newTokens = \array_slice($new, $newPosition, $fromNew);
            $respelled[] = [$kind, OperationKind::Insert === $kind ? $newTokens : $oldTokens, OperationKind::Delete === $kind ? $oldTokens : $newTokens];
            $oldPosition += $fromOld;
            $newPosition += $fromNew;
        }

        return $respelled;
    }

    /**
     * Kept white space between two changes, made part of them: deleted and inserted again.
     *
     * @param list<Operation> $operations
     *
     * @return list<array{OperationKind, list<string>, list<string>}>
     */
    private function spaces(array $operations): array
    {
        $runs = [];
        $last = \count($operations) - 1;

        foreach ($operations as $index => $operation) {
            if (OperationKind::Equal === $operation->kind && $index > 0 && $index < $last && '' === trim($operation->text())) {
                $runs[] = [OperationKind::Delete, $operation->tokens, $operation->tokens];
                $runs[] = [OperationKind::Insert, $operation->newTokens, $operation->newTokens];
            } else {
                $runs[] = [$operation->kind, $operation->tokens, $operation->newTokens];
            }
        }

        return $runs;
    }

    /**
     * Runs of edits gathered into operations: kept runs and changes alternate, and each change has its deletions
     * before its insertions. Empty runs are dropped.
     *
     * @param list<array{OperationKind, list<string>, list<string>}> $runs
     *
     * @return list<Operation>
     */
    private function group(array $runs): array
    {
        $operations = [];
        $pending = [OperationKind::Equal->value => [], OperationKind::Delete->value => [], OperationKind::Insert->value => []];

        foreach ($runs as [$kind, $tokens, $newTokens]) {
            if (OperationKind::Equal === $kind) {
                $this->flush($operations, $pending, OperationKind::Delete);
                $this->flush($operations, $pending, OperationKind::Insert);
            } else {
                $this->flush($operations, $pending, OperationKind::Equal);
            }

            $pending[$kind->value][] = [$tokens, $newTokens];
        }

        foreach (OperationKind::cases() as $kind) {
            $this->flush($operations, $pending, $kind);
        }

        return $operations;
    }

    /**
     * @param list<Operation>                                        $operations
     * @param array<string, list<array{list<string>, list<string>}>> $pending
     */
    private function flush(array &$operations, array &$pending, OperationKind $kind): void
    {
        $tokens = array_merge(...array_column($pending[$kind->value], 0));
        $newTokens = array_merge(...array_column($pending[$kind->value], 1));
        $pending[$kind->value] = [];

        if ([] !== $tokens) {
            $operations[] = new Operation($kind, $tokens, $newTokens);
        }
    }
}
