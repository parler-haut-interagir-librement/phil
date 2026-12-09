<?php

declare(strict_types=1);

namespace Phil\TimelineBundle\Application;

use Phil\TimelineBundle\Domain\ValueObject\Era;
use Phil\TimelineBundle\Domain\ValueObject\Thread;
use Phil\TimelineBundle\Domain\ValueObject\Timeline;

/**
 * A timeline ready to show: its entries in order, gathered by era and by thread.
 *
 * An entry falls in the first era, by start, that holds it, so that a page shows it once even where eras overlap.
 */
final readonly class TimelineView
{
    /** @var list<EraSection> */
    public array $eras;

    /** @var list<Item> the entries of no era */
    public array $loose;

    /** @var list<Lane> */
    public array $lanes;

    /**
     * @param list<Item> $items     the entries, in order
     * @param bool       $truncated whether the sources held more entries than the timeline shows
     */
    public function __construct(public Timeline $timeline, public array $items, public bool $truncated)
    {
        $byEra = array_fill_keys(array_map(static fn (Era $era): string => $era->id, $timeline->eras), []);
        $loose = [];
        $byThread = array_fill_keys(array_map(static fn (Thread $thread): string => $thread->id, $timeline->threads), []);
        $unthreaded = [];

        foreach ($items as $item) {
            $placed = false;

            foreach ($timeline->eras as $era) {
                if ($era->holds($item->entry)) {
                    $byEra[$era->id][] = $item;
                    $placed = true;

                    break;
                }
            }

            if (!$placed) {
                $loose[] = $item;
            }

            if (null === $item->thread) {
                $unthreaded[] = $item;
            } else {
                $byThread[$item->thread->id][] = $item;
            }
        }

        $eras = [];

        foreach ($timeline->eras as $era) {
            $eras[] = new EraSection($era, $byEra[$era->id]);
        }

        $lanes = [];

        foreach ($timeline->threads as $thread) {
            $lanes[] = new Lane($thread, $byThread[$thread->id]);
        }

        if ([] !== $unthreaded) {
            $lanes[] = new Lane(null, $unthreaded);
        }

        $this->eras = $eras;
        $this->loose = $loose;
        $this->lanes = $lanes;
    }

    public function isEmpty(): bool
    {
        return [] === $this->items;
    }
}
