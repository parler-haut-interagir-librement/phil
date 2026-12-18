<?php

declare(strict_types=1);

namespace Phil\OpenData;

/**
 * Suppresses the small counts of an aggregate, then the counts that would give them away.
 *
 * A count from 1 to the threshold minus one is suppressed first. A line of the table is the rows that differ only by
 * one dimension: a reader who knows its total, from another table or another year, works out a count suppressed alone
 * in its line. So while a line holds exactly one suppressed count, its smallest other count is suppressed too, the
 * smallest above zero first, until every line holds none or at least two. Zeros are kept: they single out no one.
 */
final readonly class SmallCellSuppression
{
    public function __construct(
        private int $threshold,
    ) {
    }

    /**
     * @param list<list<string>> $dimensions the cells of the dimensions of each row
     * @param list<int>          $counts     the count of each row, in the same order
     *
     * @return array{counts: list<?int>, primary: int, complementary: int} the counts, `null` where suppressed
     */
    public function apply(array $dimensions, array $counts): array
    {
        $suppressed = array_map(fn (int $count): bool => $count > 0 && $count < $this->threshold, $counts);
        $primary = \count(array_filter($suppressed));
        $complementary = 0;
        $lines = $this->lines($dimensions);

        do {
            $changed = false;

            foreach ($lines as $line) {
                $hidden = array_filter($line, static fn (int $row): bool => $suppressed[$row]);

                if (1 !== \count($hidden)) {
                    continue;
                }

                $suppressed[$this->smallestShown($line, $counts, $suppressed)] = true;
                ++$complementary;
                $changed = true;
            }
        } while ($changed);

        return [
            'counts' => array_map(static fn (int $count, bool $hidden): ?int => $hidden ? null : $count, $counts, $suppressed),
            'primary' => $primary,
            'complementary' => $complementary,
        ];
    }

    /**
     * The rows that share every dimension but one, for each dimension in turn; a line of a single row has no sum to
     * give anything away.
     *
     * @param list<list<string>> $dimensions
     *
     * @return list<non-empty-list<int>>
     */
    private function lines(array $dimensions): array
    {
        $lines = [];

        $first = reset($dimensions);

        foreach (false === $first ? [] : array_keys($first) as $varying) {
            $groups = [];

            foreach ($dimensions as $row => $cells) {
                $groups[json_encode(array_diff_key($cells, [$varying => null]), \JSON_THROW_ON_ERROR)][] = $row;
            }

            foreach ($groups as $group) {
                if (\count($group) > 1) {
                    $lines[] = $group;
                }
            }
        }

        return $lines;
    }

    /**
     * @param non-empty-list<int> $line
     * @param list<int>           $counts
     * @param array<int, bool>    $suppressed
     */
    private function smallestShown(array $line, array $counts, array $suppressed): int
    {
        $chosen = null;

        foreach ($line as $row) {
            if ($suppressed[$row]) {
                continue;
            }

            // A zero sorts after every other count: suppressing it hides nothing.
            if (null === $chosen || $this->rank($counts[$row]) < $this->rank($counts[$chosen])) {
                $chosen = $row;
            }
        }

        \assert(null !== $chosen, 'A line of two rows or more with one suppressed count has another one shown.');

        return $chosen;
    }

    private function rank(int $count): int
    {
        return 0 === $count ? \PHP_INT_MAX : $count;
    }
}
