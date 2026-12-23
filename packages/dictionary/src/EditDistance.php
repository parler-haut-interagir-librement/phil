<?php

declare(strict_types=1);

namespace Phil\Dictionary;

/**
 * How many edits turn one word into another: an insertion, a deletion, a substitution or the transposition of two
 * adjacent characters each count one (the optimal string alignment distance), over Unicode code points so that « é »
 * is one character.
 */
final class EditDistance
{
    public static function between(string $from, string $to): int
    {
        $source = mb_str_split($from, 1, 'UTF-8');
        $target = mb_str_split($to, 1, 'UTF-8');
        $rows = \count($source);
        $columns = \count($target);

        $distances = [range(0, $columns)];
        for ($row = 1; $row <= $rows; ++$row) {
            $distances[$row] = [$row];
            for ($column = 1; $column <= $columns; ++$column) {
                $substitution = $source[$row - 1] === $target[$column - 1] ? 0 : 1;
                $distances[$row][$column] = min(
                    $distances[$row - 1][$column] + 1,
                    $distances[$row][$column - 1] + 1,
                    $distances[$row - 1][$column - 1] + $substitution,
                );
                if ($row > 1 && $column > 1
                    && $source[$row - 1] === $target[$column - 2]
                    && $source[$row - 2] === $target[$column - 1]) {
                    $distances[$row][$column] = min($distances[$row][$column], $distances[$row - 2][$column - 2] + 1);
                }
            }
        }

        return $distances[$rows][$columns];
    }
}
