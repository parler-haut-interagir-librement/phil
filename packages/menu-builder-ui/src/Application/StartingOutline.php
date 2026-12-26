<?php

declare(strict_types=1);

namespace Phil\MenuBuilderUi\Application;

use Phil\MenuBuilderUi\Domain\Exception\InvalidOutline;
use Phil\MenuBuilderUi\Domain\ValueObject\Destination;
use Phil\MenuBuilderUi\Domain\ValueObject\MenuOutline;
use Phil\MenuBuilderUi\Domain\ValueObject\OutlineEntry;
use Phil\MenuBundle\Application\MenuContext;
use Phil\MenuBundle\Domain\MenuItem;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * The default menu as an outline, for the first editing not to start from nothing. An item keeps its place and its
 * label in each language; it keeps its link when a destination leads to the same place.
 */
final readonly class StartingOutline
{
    /** How many destinations are compared with the items. */
    private const int DESTINATIONS = 500;

    /**
     * @param list<string> $locales
     */
    public function __construct(
        private Destinations $destinations,
        private array $locales = ['en'],
        private ?TranslatorInterface $translator = null,
    ) {
    }

    public function of(StoredMenu $menu): MenuOutline
    {
        $labels = [];
        $items = [];

        foreach ($this->locales as $locale) {
            $default = $menu->default(new MenuContext(locale: $locale));

            foreach (self::flat($default->items) as [$under, $item]) {
                $path = $under.'/'.$item->key;
                $items[$under][$path] ??= $item;
                $labels[$path][$locale] = null !== $default->translationDomain && $this->translator instanceof TranslatorInterface
                    ? $this->translator->trans($item->label, [], $default->translationDomain, $locale)
                    : $item->label;
            }
        }

        if ([] === $items) {
            return MenuOutline::of();
        }

        $destinations = $this->destinations->offer('', $this->locales[0] ?? 'en', self::DESTINATIONS)->destinations;
        $entries = [];

        foreach (self::ordered($items) as $path => [$depth, $item]) {
            $destination = array_find($destinations, static fn (Destination $candidate): bool => $candidate->isTargetOf($item));
            $texts = array_map(static fn (string $label): string => mb_substr($label, 0, OutlineEntry::MAX_LABEL, 'UTF-8'), $labels[$path] ?? []);
            $entries[] = OutlineEntry::of(OutlineEntry::newKey(), $texts, $destination?->id, min($depth, MenuOutline::MAX_LEVELS - 1));
        }

        try {
            return MenuOutline::arranged($entries, $menu->maxLevels);
        } catch (InvalidOutline) {
            // More entries than an outline holds: the default was not made to be edited here.
            return MenuOutline::of();
        }
    }

    /**
     * The items from top to bottom, each with the path of keys of the one that holds it.
     *
     * @param list<MenuItem> $items
     *
     * @return iterable<array{string, MenuItem}>
     */
    private static function flat(array $items, string $under = ''): iterable
    {
        foreach ($items as $item) {
            yield [$under, $item];
            yield from self::flat($item->children, $under.'/'.$item->key);
        }
    }

    /**
     * The items of every language, by path, each with its depth. One that a single language has stays under its parent.
     *
     * @param array<string, array<string, MenuItem>> $items by the path of the one that holds them, then by their own
     *
     * @return iterable<string, array{int, MenuItem}>
     */
    private static function ordered(array $items, string $under = '', int $depth = 0): iterable
    {
        foreach ($items[$under] ?? [] as $path => $item) {
            yield $path => [$depth, $item];
            yield from self::ordered($items, $path, $depth + 1);
        }
    }
}
