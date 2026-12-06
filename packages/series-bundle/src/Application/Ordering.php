<?php

declare(strict_types=1);

namespace Phil\SeriesBundle\Application;

use Phil\SeriesBundle\Domain\Model\Entry;
use Phil\SeriesBundle\Domain\Model\Season;

/**
 * Places from 1 without a gap: an item moved before or after another, and the entries kept together by season.
 *
 * @internal
 */
final class Ordering
{
    private function __construct()
    {
    }

    /**
     * The items with one of them taken out and put back just before or just after the anchor; the item is left out
     * when the anchor is not among the items.
     *
     * @template T of Entry|Season
     *
     * @param list<T> $items
     * @param T       $item
     * @param T       $anchor
     *
     * @return list<T>
     */
    public static function moved(array $items, Entry|Season $item, Entry|Season $anchor, bool $after): array
    {
        $moved = [];

        foreach ($items as $other) {
            if ($other->id() === $item->id()) {
                continue;
            }

            if (!$after && $other->id() === $anchor->id()) {
                $moved[] = $item;
            }

            $moved[] = $other;

            if ($after && $other->id() === $anchor->id()) {
                $moved[] = $item;
            }
        }

        return $moved;
    }

    /**
     * Puts the items at the places 1 to n in their order, and answers those whose place changed.
     *
     * @template T of Entry|Season
     *
     * @param list<T> $items
     *
     * @return list<T>
     */
    public static function placed(array $items): array
    {
        $changed = [];

        foreach ($items as $index => $item) {
            if ($item->position() !== $index + 1) {
                $item instanceof Entry ? $item->place($index + 1, $item->seasonId()) : $item->place($index + 1);
                $changed[] = $item;
            }
        }

        return $changed;
    }

    /**
     * The entries grouped by season in the order of the seasons, each group in the order it had; an entry of none of
     * the seasons is left out.
     *
     * @param list<Entry>  $entries
     * @param list<Season> $seasons
     *
     * @return list<Entry>
     */
    public static function bySeason(array $entries, array $seasons): array
    {
        $grouped = [];

        foreach ($seasons as $season) {
            foreach ($entries as $entry) {
                if ($entry->seasonId() === $season->id()) {
                    $grouped[] = $entry;
                }
            }
        }

        return $grouped;
    }
}
