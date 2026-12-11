<?php

declare(strict_types=1);

namespace Phil\QrMenu\Format;

use Closure;
use JsonException;
use Phil\Money\Currency;
use Phil\Money\Exception\MoneyException;
use Phil\Money\Money;
use Phil\QrMenu\Allergen;
use Phil\QrMenu\Availability;
use Phil\QrMenu\Diet;
use Phil\QrMenu\Exception\InvalidMenu;
use Phil\QrMenu\Menu;
use Phil\QrMenu\MenuItem;
use Phil\QrMenu\MenuSection;
use Phil\QrMenu\Variant;

/**
 * The stored form of a menu, for a JSON column or a file an application imports. Prices are decimal strings in the
 * menu's one currency, never floats. The reader is strict: an unknown key, a wrong type or a broken rule is refused
 * with its place, such as `sections[0].items[2].price`, and nothing is guessed. A key at its default is not written.
 */
final class MenuJson
{
    /** Ten times a menu of a thousand items with long descriptions: larger is refused before it is parsed. */
    public const int MAX_BYTES = 4 * 1024 * 1024;

    private const int MAX_DEPTH = 10;

    public static function encode(Menu $menu): string
    {
        return json_encode(self::toArray($menu), \JSON_UNESCAPED_SLASHES | \JSON_UNESCAPED_UNICODE | \JSON_THROW_ON_ERROR);
    }

    /**
     * @throws InvalidMenu when the text is not JSON, is too large, or does not hold a valid menu
     */
    public static function decode(string $json): Menu
    {
        if (\strlen($json) > self::MAX_BYTES) {
            throw InvalidMenu::because(\sprintf('the stored menu is larger than %d bytes', self::MAX_BYTES));
        }

        try {
            $data = json_decode($json, true, self::MAX_DEPTH, \JSON_THROW_ON_ERROR);
        } catch (JsonException $jsonException) {
            throw InvalidMenu::because('the stored menu is not JSON: '.$jsonException->getMessage());
        }

        return self::fromArray($data);
    }

    /**
     * @return array<string, mixed>
     */
    public static function toArray(Menu $menu): array
    {
        return [
            'id' => $menu->id,
            'title' => $menu->title,
            'locale' => $menu->locale,
            'currency' => $menu->currency()?->code,
            'sections' => array_map(static fn (MenuSection $section): array => [
                'id' => $section->id,
                'title' => $section->title,
                ...self::unlessDefault('description', $section->description, ''),
                'items' => array_map(self::item(...), $section->items),
            ], $menu->sections),
        ];
    }

    /**
     * @throws InvalidMenu when the data does not hold a valid menu
     */
    public static function fromArray(mixed $data): Menu
    {
        $menu = self::object($data, '', ['id', 'title', 'locale', 'currency', 'sections']);
        $currencyCode = $menu['currency'];
        $currency = null;

        if (null !== $currencyCode) {
            $code = self::string($currencyCode, 'currency');

            try {
                $currency = Currency::of($code);
            } catch (MoneyException) {
                throw InvalidMenu::at('currency', \sprintf('"%s" is not an ISO 4217 currency', $code));
            }
        }

        $sections = [];

        foreach (self::list($menu['sections'], 'sections') as $index => $section) {
            $sections[] = self::section($section, 'sections['.$index.']', $currency);
        }

        return self::build('', static fn (): Menu => new Menu(
            self::string($menu['id'], 'id'),
            self::string($menu['title'], 'title'),
            self::string($menu['locale'], 'locale'),
            $sections,
        ));
    }

    /**
     * @return array<string, mixed>
     */
    private static function item(MenuItem $item): array
    {
        return [
            'id' => $item->id,
            'name' => $item->name,
            'price' => $item->price->toDecimal(),
            ...self::unlessDefault('description', $item->description, ''),
            ...self::unlessDefault('allergens', array_map(static fn (Allergen $allergen): string => $allergen->value, $item->allergens), []),
            ...self::unlessDefault('diets', array_map(static fn (Diet $diet): string => $diet->value, $item->diets), []),
            ...self::unlessDefault('availability', $item->availability->value, Availability::Available->value),
            ...self::unlessDefault('variants', array_map(static fn (Variant $variant): array => [
                'id' => $variant->id,
                'label' => $variant->label,
                'price' => $variant->price->toDecimal(),
                ...self::unlessDefault('availability', $variant->availability->value, Availability::Available->value),
            ], $item->variants), []),
        ];
    }

    private static function section(mixed $data, string $path, ?Currency $currency): MenuSection
    {
        $section = self::object($data, $path, ['id', 'title', 'items'], ['description']);
        $items = [];

        foreach (self::list($section['items'], $path.'.items') as $index => $item) {
            $items[] = self::menuItem($item, $path.'.items['.$index.']', $currency);
        }

        return self::build($path, static fn (): MenuSection => new MenuSection(
            self::string($section['id'], $path.'.id'),
            self::string($section['title'], $path.'.title'),
            $items,
            self::string($section['description'] ?? '', $path.'.description'),
        ));
    }

    private static function menuItem(mixed $data, string $path, ?Currency $currency): MenuItem
    {
        $item = self::object($data, $path, ['id', 'name', 'price'], ['description', 'allergens', 'diets', 'availability', 'variants']);
        $allergens = [];
        $diets = [];
        $variants = [];

        foreach (self::list($item['allergens'] ?? [], $path.'.allergens') as $index => $allergen) {
            $allergens[] = self::enum(Allergen::tryFrom(...), $allergen, $path.'.allergens['.$index.']', 'an allergen');
        }

        foreach (self::list($item['diets'] ?? [], $path.'.diets') as $index => $diet) {
            $diets[] = self::enum(Diet::tryFrom(...), $diet, $path.'.diets['.$index.']', 'a diet');
        }

        foreach (self::list($item['variants'] ?? [], $path.'.variants') as $index => $variant) {
            $variants[] = self::variant($variant, $path.'.variants['.$index.']', $currency);
        }

        return self::build($path, static fn (): MenuItem => new MenuItem(
            self::string($item['id'], $path.'.id'),
            self::string($item['name'], $path.'.name'),
            self::money($item['price'], $path.'.price', $currency),
            self::string($item['description'] ?? '', $path.'.description'),
            $allergens,
            $diets,
            self::availability($item['availability'] ?? null, $path.'.availability'),
            $variants,
        ));
    }

    private static function variant(mixed $data, string $path, ?Currency $currency): Variant
    {
        $variant = self::object($data, $path, ['id', 'label', 'price'], ['availability']);

        return self::build($path, static fn (): Variant => new Variant(
            self::string($variant['id'], $path.'.id'),
            self::string($variant['label'], $path.'.label'),
            self::money($variant['price'], $path.'.price', $currency),
            self::availability($variant['availability'] ?? null, $path.'.availability'),
        ));
    }

    private static function money(mixed $data, string $path, ?Currency $currency): Money
    {
        $amount = self::string($data, $path);

        if (!$currency instanceof Currency) {
            throw InvalidMenu::at($path, "a price needs the menu's currency");
        }

        try {
            return Money::ofDecimal($amount, $currency);
        } catch (MoneyException) {
            throw InvalidMenu::at($path, \sprintf('"%s" is not a decimal amount in %s', $amount, $currency->code));
        }
    }

    private static function availability(mixed $data, string $path): Availability
    {
        return null === $data ? Availability::Available : self::enum(Availability::tryFrom(...), $data, $path, 'an availability');
    }

    /**
     * @template T of \BackedEnum
     *
     * @param Closure(string): ?T $tryFrom
     *
     * @return T
     */
    private static function enum(Closure $tryFrom, mixed $data, string $path, string $what): object
    {
        $value = self::string($data, $path);

        return $tryFrom($value) ?? throw InvalidMenu::at($path, \sprintf('"%s" is not %s', $value, $what));
    }

    /**
     * Runs a constructor, and gives the rule it breaks the place of the part it builds.
     *
     * @template T
     *
     * @param Closure(): T $build
     *
     * @return T
     */
    private static function build(string $path, Closure $build): mixed
    {
        try {
            return $build();
        } catch (InvalidMenu $invalidMenu) {
            if ('' !== $invalidMenu->path) {
                throw $invalidMenu;
            }

            throw InvalidMenu::at($path, $invalidMenu->reason);
        }
    }

    /**
     * @param list<string> $required
     * @param list<string> $optional
     *
     * @return array<string, mixed>
     */
    private static function object(mixed $data, string $path, array $required, array $optional = []): array
    {
        if (!\is_array($data) || ([] !== $data && array_is_list($data))) {
            throw InvalidMenu::at($path, 'not an object');
        }

        $object = [];

        foreach ($required as $key) {
            if (!\array_key_exists($key, $data)) {
                throw InvalidMenu::at($path, \sprintf('no "%s"', $key));
            }

            $object[$key] = $data[$key];
        }

        foreach ($optional as $key) {
            if (\array_key_exists($key, $data)) {
                $object[$key] = $data[$key];
            }
        }

        foreach (array_keys($data) as $key) {
            if (!\array_key_exists($key, $object)) {
                throw InvalidMenu::at($path, \sprintf('an unknown key "%s"', $key));
            }
        }

        return $object;
    }

    /**
     * @return list<mixed>
     */
    private static function list(mixed $data, string $path): array
    {
        if (!\is_array($data) || !array_is_list($data)) {
            throw InvalidMenu::at($path, 'not a list');
        }

        return $data;
    }

    private static function string(mixed $data, string $path): string
    {
        if (!\is_string($data)) {
            throw InvalidMenu::at($path, 'not a string');
        }

        return $data;
    }

    /**
     * @return array<string, mixed>
     */
    private static function unlessDefault(string $key, mixed $value, mixed $default): array
    {
        return $value === $default ? [] : [$key => $value];
    }
}
