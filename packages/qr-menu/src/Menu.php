<?php

declare(strict_types=1);

namespace Phil\QrMenu;

use Phil\Money\Currency;
use Phil\QrMenu\Exception\InvalidMenu;
use Phil\QrMenu\Exception\UnknownItem;
use Phil\QrMenu\Internal\Rules;

/**
 * A menu in one language, as guests read it at a table or a counter: its sections, in order, and their items, every
 * one priced in the same currency. A menu is immutable and always valid; an item that sells out or comes back is a
 * new menu, from `withAvailability()`. An application that offers its menu in several languages keeps one menu per
 * language, with the same ids.
 */
final readonly class Menu
{
    public const int MAX_TITLE_LENGTH = 200;

    public const int MAX_SECTIONS = 100;

    public const int MAX_ITEMS = 1000;

    public string $id;

    public string $title;

    /**
     * @param string            $locale   the language of the texts, a BCP 47 tag such as `fr-CA`
     * @param list<MenuSection> $sections
     *
     * @throws InvalidMenu when the id, the title or the locale breaks a rule, two sections or two items share an id,
     *                     there are more than 100 sections or 1000 items, or two items are priced in different
     *                     currencies
     */
    public function __construct(
        string $id,
        string $title,
        public string $locale,
        public array $sections = [],
    ) {
        $this->id = Rules::id($id, 'the menu');
        $this->title = Rules::text($title, 'the title of the menu', self::MAX_TITLE_LENGTH);

        if (1 !== preg_match('/^[a-z]{2,3}(?:-[A-Za-z0-9]{2,8})*$/D', $locale)) {
            throw InvalidMenu::because(\sprintf('the locale "%s" is not a BCP 47 tag such as "fr-CA"', $locale));
        }

        if (\count($sections) > self::MAX_SECTIONS) {
            throw InvalidMenu::because(\sprintf('the menu has more than %d sections', self::MAX_SECTIONS));
        }

        $sectionIds = [];
        $itemIds = [];
        $currency = null;

        foreach ($sections as $section) {
            if (isset($sectionIds[$section->id])) {
                throw InvalidMenu::because(\sprintf('the menu has two sections "%s"', $section->id));
            }

            $sectionIds[$section->id] = $section->id;

            foreach ($section->items as $item) {
                if (isset($itemIds[$item->id])) {
                    throw InvalidMenu::because(\sprintf('the menu has two items "%s"', $item->id));
                }

                $itemIds[$item->id] = $item->id;
                $currency ??= $item->price->currency;

                if (!$item->price->currency->equals($currency)) {
                    throw InvalidMenu::because(\sprintf('the item "%s" is not priced in %s', $item->id, $currency->code));
                }
            }
        }

        if (\count($itemIds) > self::MAX_ITEMS) {
            throw InvalidMenu::because(\sprintf('the menu has more than %d items', self::MAX_ITEMS));
        }
    }

    /**
     * The currency of every price; null for a menu without items.
     */
    public function currency(): ?Currency
    {
        return $this->items()[0]->price->currency ?? null;
    }

    /**
     * @return list<MenuItem> every item, hidden or not, in the order of the menu
     */
    public function items(): array
    {
        return array_merge(...array_map(static fn (MenuSection $section): array => $section->items, $this->sections));
    }

    /**
     * @throws UnknownItem when the menu has no such item
     */
    public function item(string $id): MenuItem
    {
        foreach ($this->items() as $item) {
            if ($item->id === $id) {
                return $item;
            }
        }

        throw new UnknownItem($id);
    }

    /**
     * The menu with one item, or one variant of it, sold out, back, or hidden: the change an inventory or the
     * counter makes while guests read the menu.
     *
     * @throws UnknownItem when the menu has no such item, or the item no such variant
     */
    public function withAvailability(string $itemId, Availability $availability, ?string $variantId = null): self
    {
        $changed = $this->item($itemId)->withAvailability($availability, $variantId);

        return $this->withSections(array_map(
            static fn (MenuSection $section): MenuSection => $section->withItems(array_map(
                static fn (MenuItem $item): MenuItem => $item->id === $itemId ? $changed : $item,
                $section->items,
            )),
            $this->sections,
        ));
    }

    /**
     * The menu the guests read: without its hidden items and variants, nor the sections left empty.
     */
    public function listed(): self
    {
        $sections = [];

        foreach ($this->sections as $section) {
            $items = [];

            foreach ($section->items as $item) {
                if ($item->isListed()) {
                    $items[] = $item->with(variants: $item->listedVariants());
                }
            }

            if ([] !== $items) {
                $sections[] = $section->withItems($items);
            }
        }

        return $this->withSections($sections);
    }

    /**
     * @param list<MenuSection> $sections
     */
    public function withSections(array $sections): self
    {
        return new self($this->id, $this->title, $this->locale, $sections);
    }
}
