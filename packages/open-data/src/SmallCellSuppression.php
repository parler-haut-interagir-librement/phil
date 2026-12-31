<?php

declare(strict_types=1);

namespace Phil\OpenData;

use Phil\OpenData\Exception\PublicationRefused;

/**
 * Suppresses the small counts of an aggregate, then the counts that would give them away.
 *
 * A count from 1 to the threshold minus one is suppressed first. A line of the table is the rows that differ only by
 * one dimension: a reader who knows its total, from another table or another year, works out a count suppressed alone
 * in its line. So while a line holds exactly one suppressed count, its smallest other count is suppressed too, the
 * smallest above zero first, until every line holds none or at least two. Zeros are kept: they single out no one.
 *
 * Given the earlier versions a reader still has, it also holds when the files are put side by side:
 * - of the counts it may take, it takes first one an earlier version suppresses, and of equal ones the first by its
 *   dimensions, so that the same table suppresses the same counts whatever the order of its rows;
 * - a count an earlier version shows with the same value hides nothing, and does not count as a second one;
 * - a line where nothing shows a change since an earlier version keeps at least two of the counts suppressed there;
 * - when no other count is left to take, the table is refused.
 */
final readonly class SmallCellSuppression
{
    public function __construct(
        private int $threshold,
    ) {
    }

    /**
     * @param list<list<string>>  $dimensions the cells of the dimensions of each row
     * @param list<int>           $counts     the count of each row, in the same order
     * @param list<EarlierCounts> $earlier    the versions of the same table still published
     *
     * @return array{counts: list<?int>, primary: int, complementary: int} the counts, `null` where suppressed
     *
     * @throws PublicationRefused when an earlier version gives a small count away whatever else is suppressed
     */
    public function apply(array $dimensions, array $counts, array $earlier = []): array
    {
        $keys = array_map(EarlierCounts::key(...), $dimensions);
        $suppressed = array_map(fn (int $count): bool => $count > 0 && $count < $this->threshold, $counts);
        $primary = \count(array_filter($suppressed));
        $shownBy = $this->shownBy($keys, $counts, $earlier);

        foreach (array_keys(array_filter($suppressed)) as $row) {
            if (isset($shownBy[$row])) {
                throw $this->givenAway($shownBy[$row]);
            }
        }

        $order = $this->order($keys, $counts, $earlier);
        $lines = $this->lines($dimensions);

        do {
            $before = $suppressed;

            foreach ($lines as $line) {
                $suppressed = $this->covered($line, $order, $suppressed, $shownBy);
            }

            foreach ($earlier as $version) {
                $suppressed = $this->kept($version, $keys, $counts, $suppressed);
            }
        } while ($before !== $suppressed);

        return [
            'counts' => array_map(static fn (int $count, bool $hidden): ?int => $hidden ? null : $count, $counts, $suppressed),
            'primary' => $primary,
            'complementary' => \count(array_filter($suppressed)) - $primary,
        ];
    }

    /**
     * The day of an earlier version that shows the count of a row with the same value, by row. A zero is left out: it
     * is taken only when nothing else is left, and hides nothing even in a single table.
     *
     * @param list<string>        $keys
     * @param list<int>           $counts
     * @param list<EarlierCounts> $earlier
     *
     * @return array<int, string>
     */
    private function shownBy(array $keys, array $counts, array $earlier): array
    {
        $days = [];

        foreach ($counts as $row => $count) {
            foreach ($earlier as $version) {
                if (0 !== $count && $version->shows($keys[$row], $count)) {
                    $days[$row] = $version->day;
                }
            }
        }

        return $days;
    }

    /**
     * The rows in the order their counts are taken to cover another.
     *
     * @param list<string>        $keys
     * @param list<int>           $counts
     * @param list<EarlierCounts> $earlier
     *
     * @return list<int>
     */
    private function order(array $keys, array $counts, array $earlier): array
    {
        $rank = static fn (int $row): array => [
            0 === $counts[$row],
            !array_any($earlier, static fn (EarlierCounts $version): bool => $version->suppresses($keys[$row])),
            $counts[$row],
        ];
        $rows = array_keys($counts);
        usort($rows, static fn (int $a, int $b): int => [...$rank($a), $keys[$a]] <=> [...$rank($b), $keys[$b]]);

        return $rows;
    }

    /**
     * Suppresses a second count of a line that hides only one.
     *
     * @param non-empty-list<int> $line
     * @param list<int>           $order
     * @param list<bool>          $suppressed
     * @param array<int, string>  $shownBy
     *
     * @return list<bool>
     */
    private function covered(array $line, array $order, array $suppressed, array $shownBy): array
    {
        $hidden = array_filter($line, static fn (int $row): bool => $suppressed[$row] && !isset($shownBy[$row]));

        if (1 !== \count($hidden)) {
            return $suppressed;
        }

        $taken = array_find($order, static fn (int $row): bool => \in_array($row, $line, true) && !$suppressed[$row] && !isset($shownBy[$row]));

        if (null === $taken) {
            throw $this->givenAway(max('', ...array_intersect_key($shownBy, array_flip($line))));
        }

        $suppressed[$taken] = true;

        return array_values($suppressed);
    }

    /**
     * Suppresses again the counts an earlier version suppresses in a line, when fewer than two of them would stay
     * hidden and no count shown in both versions differs: the reader would fill that version with this one.
     *
     * @param list<string> $keys
     * @param list<int>    $counts
     * @param list<bool>   $suppressed
     *
     * @return list<bool>
     */
    private function kept(EarlierCounts $version, array $keys, array $counts, array $suppressed): array
    {
        $rows = array_flip($keys);

        foreach ($this->lines($version->dimensions) as $line) {
            $lineKeys = array_map(static fn (int $row): string => EarlierCounts::key($version->dimensions[$row]), $line);
            $hidden = array_filter($lineKeys, $version->suppresses(...));
            $stillHidden = array_filter($hidden, static fn (string $key): bool => !isset($rows[$key]) || $suppressed[$rows[$key]]);

            if (\count($stillHidden) > 1 || array_any($lineKeys, static fn (string $key): bool => isset($rows[$key]) && !$suppressed[$rows[$key]] && $version->showsAnother($key, $counts[$rows[$key]]))) {
                continue;
            }

            foreach ($hidden as $key) {
                if (isset($rows[$key])) {
                    $suppressed[$rows[$key]] = true;
                }
            }
        }

        return array_values($suppressed);
    }

    private function givenAway(string $day): PublicationRefused
    {
        return PublicationRefused::because(\sprintf('a reader would work out a small count by comparing this version with the one of %s, still published; withdraw that one first', $day));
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
}
