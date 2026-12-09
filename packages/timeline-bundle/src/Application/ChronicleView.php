<?php

declare(strict_types=1);

namespace Phil\TimelineBundle\Application;

/**
 * A timeline told by place: each place with its entries, the places in the order of their first entry, then the
 * entries that name no place. Two entries are at the same place when their places have the same identifier; the
 * first entry gives the place its label and its coordinates.
 */
final readonly class ChronicleView
{
    /** @var list<PlaceEntries> */
    public array $places;

    /** @var list<Item> */
    public array $unplaced;

    public function __construct(public TimelineView $timeline)
    {
        $places = [];
        $items = [];
        $unplaced = [];

        foreach ($timeline->items as $item) {
            $place = $item->entry->place;

            if (null === $place) {
                $unplaced[] = $item;

                continue;
            }

            $places[$place->id] ??= $place;
            $items[$place->id][] = $item;
        }

        $this->places = array_map(
            static fn (string $id): PlaceEntries => new PlaceEntries($places[$id], $items[$id]),
            array_keys($places),
        );
        $this->unplaced = $unplaced;
    }

    /**
     * The entries of a place, or null when none happened there.
     */
    public function at(string $place): ?PlaceEntries
    {
        foreach ($this->places as $entries) {
            if ($entries->place->id === $place) {
                return $entries;
            }
        }

        return null;
    }
}
