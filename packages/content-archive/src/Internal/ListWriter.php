<?php

declare(strict_types=1);

namespace Phil\ContentArchive\Internal;

use Phil\Markup\Reader\Markdown\BlockParser;

/**
 * The list of a normalized document written as Markdown.
 *
 * @internal
 */
final readonly class ListWriter
{
    public function __construct(
        private InlineWriter $inline,
        private Simplifications $simplified,
    ) {
    }

    /**
     * @param array<array-key, mixed> $data
     * @param bool                    $other whether it takes the other marker
     * @param int                     $depth how many blocks that nest hold it
     */
    public function write(array $data, bool $other, int $depth): string
    {
        $style = $data['style'] ?? null;

        return implode("\n", $this->items(self::rows($data['items'] ?? null), \is_string($style) ? $style : '', $this->start($data), $other, $depth));
    }

    /**
     * @param array<array-key, mixed> $data
     */
    private function start(array $data): int
    {
        $meta = \is_array($data['meta'] ?? null) ? $data['meta'] : [];
        $start = $meta['start'] ?? 1;

        if ('numeric' !== ($meta['counterType'] ?? 'numeric')) {
            $this->simplified->add('list.counterType');
        }

        return \is_int($start) && $start >= 0 && $start <= 999_999_999 ? $start : 1;
    }

    /**
     * @param list<array<array-key, mixed>> $items
     *
     * @return list<string>
     */
    private function items(array $items, string $style, int $start, bool $other, int $depth): array
    {
        $lines = [];

        foreach ($items as $position => $item) {
            $marker = 'ordered' === $style ? ($start + $position).($other ? ')' : '.') : ($other ? '*' : '-');
            $indent = str_repeat(' ', \strlen($marker) + 1);

            array_push($lines, ...$this->content($item, $style, $marker, $indent), ...$this->nested(self::rows($item['items'] ?? null), $style, $indent, $other, $depth));
        }

        return $lines;
    }

    /**
     * The text of an item. The space after a box stays: without it, an empty item makes a plain list of the whole.
     *
     * @param array<array-key, mixed> $item
     *
     * @return list<string>
     */
    private function content(array $item, string $style, string $marker, string $indent): array
    {
        $lines = $this->inline->lines($item['content'] ?? null);
        $first = array_shift($lines);
        $rest = array_map(static fn (string $line): string => rtrim($indent.$line, ' '), $lines);

        if ('checklist' !== $style) {
            return [rtrim($marker.' '.$first, ' '), ...$rest];
        }

        $meta = \is_array($item['meta'] ?? null) ? $item['meta'] : [];

        return [$marker.(true === ($meta['checked'] ?? false) ? ' [x] ' : ' [ ] ').$first, ...$rest];
    }

    /**
     * The items an item holds, indented under it; those nested deeper than the reader follows come after it.
     *
     * @param list<array<array-key, mixed>> $items
     *
     * @return list<string>
     */
    private function nested(array $items, string $style, string $indent, bool $other, int $depth): array
    {
        if ([] === $items) {
            return [];
        }

        if ($depth + 1 >= BlockParser::MAX_DEPTH) {
            $this->simplified->add('list.depth');

            return $this->items($items, $style, 1, $other, $depth);
        }

        return array_map(static fn (string $line): string => $indent.$line, $this->items($items, $style, 1, false, $depth + 1));
    }

    /**
     * @return list<array<array-key, mixed>>
     */
    private static function rows(mixed $value): array
    {
        return \is_array($value) ? array_values(array_filter($value, \is_array(...))) : [];
    }
}
