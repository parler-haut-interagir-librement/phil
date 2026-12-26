<?php

declare(strict_types=1);

namespace Phil\MenuBuilderUi\Tests\Unit;

use Phil\MenuBuilderUi\Domain\ValueObject\MenuOutline;
use Phil\MenuBuilderUi\Domain\ValueObject\OutlineEntry;

/**
 * Outlines written as `a0 b1 c1`: the key of each entry, a letter, and its depth.
 */
final readonly class Outlines
{
    public static function of(string $written): MenuOutline
    {
        return MenuOutline::of(...self::entries($written));
    }

    /**
     * @return list<OutlineEntry>
     */
    public static function entries(string $written): array
    {
        return '' === $written ? [] : array_map(static fn (string $entry): OutlineEntry => OutlineEntry::of($entry[0], ['en' => strtoupper($entry[0])], depth: (int) substr($entry, 1)), explode(' ', $written));
    }

    public static function written(MenuOutline $outline): string
    {
        return implode(' ', array_map(static fn (OutlineEntry $entry): string => $entry->key.$entry->depth, $outline->entries));
    }

    /**
     * Every outline of up to `$count` entries.
     *
     * @return iterable<string>
     */
    public static function all(int $count, string $before = '', int $deepest = 0): iterable
    {
        $length = '' === $before ? 0 : substr_count($before, ' ') + 1;

        if ('' !== $before) {
            yield $before;
        }

        if ($length === $count) {
            return;
        }

        $key = 'abcdefghij'[$length];

        for ($depth = 0; $depth <= min($deepest, MenuOutline::MAX_LEVELS - 1); ++$depth) {
            yield from self::all($count, trim(\sprintf('%s %s%d', $before, $key, $depth)), $depth + 1);
        }
    }
}
