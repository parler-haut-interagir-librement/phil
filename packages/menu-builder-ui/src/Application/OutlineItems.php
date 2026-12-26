<?php

declare(strict_types=1);

namespace Phil\MenuBuilderUi\Application;

use Phil\MenuBuilderUi\Domain\ValueObject\Destination;
use Phil\MenuBuilderUi\Domain\ValueObject\MenuOutline;
use Phil\MenuBundle\Domain\MenuItem;

/**
 * The items `phil/menu-bundle` shows for an outline, in a language.
 *
 * An entry whose destination no longer exists stays as the title of what is under it. One that leads nowhere and holds
 * nothing is not shown.
 */
final readonly class OutlineItems
{
    /**
     * @param list<string> $locales the languages of the menus, the first one for a label missing in the visitor's
     */
    public function __construct(
        private Destinations $destinations,
        private array $locales = ['en'],
    ) {
    }

    /**
     * @return list<MenuItem>
     */
    public function of(MenuOutline $outline, ?string $locale): array
    {
        $destinations = $this->destinations->find($outline->destinations(), $locale);
        $waiting = [];

        // From the bottom up: what is under an entry is made before it, and waits for it at its own depth.
        foreach (array_reverse($outline->entries) as $entry) {
            $children = array_reverse($waiting[$entry->depth + 1] ?? []);
            unset($waiting[$entry->depth + 1]);
            $destination = $destinations[$entry->destination ?? ''] ?? null;
            $label = $entry->label($locale, $this->locales);

            if ('' === $label || (!$destination instanceof Destination && [] === $children)) {
                // The entries under one that has no label yet, in a preview, are shown in its place.
                $waiting[$entry->depth] = [...$waiting[$entry->depth] ?? [], ...array_reverse($children)];

                continue;
            }

            $item = MenuItem::of($entry->key, $label)->withChildren(...$children);
            $waiting[$entry->depth][] = $destination?->applyTo($item) ?? $item;
        }

        return array_reverse($waiting[0] ?? []);
    }
}
