<?php

declare(strict_types=1);

namespace Phil\Markup\Reader;

use Phil\Markup\Exception\InputTooComplex;
use Phil\Markup\Reader\Markdown\Context;
use Phil\Markup\Reader\Markdown\Inline;
use Phil\Ujo\Type\TableGrid;

/**
 * The data of a `table` block from the cells a reader found: the plain form, a grid of texts, when no cell spans,
 * aligns or is a header outside the heading row and the table has no caption; the rich form otherwise. Every row is
 * made as wide as the widest, its spans counted.
 *
 * A row keeps `MAX_CELLS` cells, the text of the others joined to the last, and no cell reaches past the column
 * `MAX_CELLS`: a table is at most twice as wide, whatever its spans, so that the empty cells added to even out its rows
 * grow with the number of rows, not with its square. Those empty cells count against the budget of the document's
 * tables, the `maxTableCells` of the reader, as the cells written count when the reader makes them.
 *
 * @internal
 */
final class Tables
{
    /** The most columns a cell spans. */
    public const int MAX_COLSPAN = 100;

    /** The most rows a cell spans. */
    public const int MAX_ROWSPAN = 1000;

    /** The cells a row keeps, and the column no span reaches past. */
    public const int MAX_CELLS = 64;

    /**
     * @param list<list<array{text: Inline, header: bool, colspan?: int, rowspan?: int, align?: string}>> $rows
     *
     * @return array{withHeadings: bool, caption?: Inline, content: list<list<Inline|array<string, mixed>>>}
     *
     * @throws InputTooComplex when the empty cells added take the tables of the document past their budget of cells
     */
    public static function data(Context $context, array $rows, bool $headed, ?Inline $caption = null): array
    {
        $rows = self::narrowed($rows);
        $rich = $caption instanceof Inline || array_any($rows, static fn (array $cells, int $index): bool => array_any($cells, static fn (array $cell): bool => \count($cell) > 2 || ($cell['header'] && (!$headed || 0 !== $index))));
        $content = [];

        foreach ($rows as $index => $cells) {
            $content[] = array_map(static fn (array $cell): array|Inline => $rich ? [
                'text' => $cell['text'],
                ...array_diff_key($cell, ['text' => true, 'header' => true]),
                ...$cell['header'] && (!$headed || 0 !== $index) ? ['header' => true] : [],
            ] : $cell['text'], $cells);
        }

        $layout = TableGrid::layout($content);
        $width = [] === $layout ? 0 : max(array_column($layout, 0));
        $context->cells(array_sum(array_map(static fn (array $row): int => $width - $row[0], $layout)));

        foreach ($content as $index => $cells) {
            $content[$index] = [...$cells, ...array_fill(0, $width - $layout[$index][0], Inline::html(''))];
        }

        return ['withHeadings' => $headed, ...$caption instanceof Inline ? ['caption' => $caption] : [], 'content' => $content];
    }

    /**
     * The cells of a row, past `MAX_CELLS` the text of the others joined to the last, a space between each.
     *
     * @param list<array{text: Inline, header: bool, colspan?: int, rowspan?: int, align?: string}> $cells
     *
     * @return list<array{text: Inline, header: bool, colspan?: int, rowspan?: int, align?: string}>
     */
    public static function folded(array $cells): array
    {
        if (\count($cells) <= self::MAX_CELLS) {
            return $cells;
        }

        $last = $cells[self::MAX_CELLS - 1];
        $last['text'] = Inline::join(array_column(\array_slice($cells, self::MAX_CELLS - 1), 'text'), ' ');

        return [...\array_slice($cells, 0, self::MAX_CELLS - 1), $last];
    }

    /**
     * The rows with the spans of each cell narrowed, laid out as `TableGrid` lays them out: a cell spans no column past
     * `MAX_CELLS`, and a cell that starts past it, pushed there by the cells above that span rows, spans one column of
     * one row. No column past `MAX_CELLS` is then covered from above, and a row of `MAX_CELLS` cells at most is at most
     * twice as wide.
     *
     * @param list<list<array{text: Inline, header: bool, colspan?: int, rowspan?: int, align?: string}>> $rows
     *
     * @return list<list<array{text: Inline, header: bool, colspan?: int, rowspan?: int, align?: string}>>
     */
    private static function narrowed(array $rows): array
    {
        /** @var array<int, int> $carry each column, to the rows still covered from above, this one included */
        $carry = [];

        $narrowed = [];

        foreach ($rows as $cells) {
            $column = 0;
            $next = [];
            $row = [];

            foreach ($cells as $cell) {
                while (isset($carry[$column])) {
                    ++$column;
                }

                $room = max(1, self::MAX_CELLS - $column);
                $rowspan = $cell['rowspan'] ?? 1;
                $span = min($cell['colspan'] ?? 1, $room);
                $down = $column < self::MAX_CELLS ? $rowspan : 1;

                if ($span > 1) {
                    $cell['colspan'] = $span;
                } else {
                    unset($cell['colspan']);
                }

                if (1 === $down) {
                    unset($cell['rowspan']);
                }

                $row[] = $cell;

                for ($covered = $column; $covered < $column + $span && $down > 1; ++$covered) {
                    $next[$covered] = $down - 1;
                }

                $column += $span;
            }

            foreach ($carry as $covered => $left) {
                if ($left > 1) {
                    $next[$covered] ??= $left - 1;
                }
            }

            $carry = $next;
            $narrowed[] = $row;
        }

        return $narrowed;
    }

    /**
     * The spans and alignment of a cell from the values written for it, each kept when valid: spans as whole numbers
     * capped at their maximum, an alignment among `left`, `center` and `right`.
     *
     * @return array{colspan?: int, rowspan?: int, align?: string}
     */
    public static function layout(?string $colspan, ?string $rowspan, ?string $align): array
    {
        $columns = filter_var($colspan, \FILTER_VALIDATE_INT);
        $rows = filter_var($rowspan, \FILTER_VALIDATE_INT);
        $align = strtolower(trim($align ?? ''));

        return [
            ...false !== $columns && $columns > 1 ? ['colspan' => min($columns, self::MAX_COLSPAN)] : [],
            ...false !== $rows && $rows > 1 ? ['rowspan' => min($rows, self::MAX_ROWSPAN)] : [],
            ...\in_array($align, ['left', 'center', 'right'], true) ? ['align' => $align] : [],
        ];
    }
}
