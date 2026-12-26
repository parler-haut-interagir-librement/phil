<?php

declare(strict_types=1);

namespace Phil\MenuBuilderUi\Domain\ValueObject;

use Phil\MenuBuilderUi\Domain\Exception\InvalidOutline;
use Phil\MenuBundle\Domain\InvalidMenu;
use Phil\MenuBundle\Domain\MenuItem;

/**
 * A place an entry may lead to, named by the application: a route of the site, or an address `phil/menu-bundle`
 * accepts. The editor shows its title and keeps its identifier; nobody types an address.
 */
final readonly class Destination
{
    public const int MAX_ID = 190;

    private function __construct(
        public string $id,
        public string $title,
        public ?string $group,
        private MenuItem $target,
        private bool $allowLocalhost,
    ) {
    }

    /**
     * @param string                $id         stable, `page:42`: letters, digits and `_ . : / @ -`
     * @param string                $title      as the editor shows it, and the first label of a new entry
     * @param array<string, scalar> $parameters
     * @param string|null           $group      the title it is listed under
     */
    public static function route(string $id, string $title, string $route, array $parameters = [], ?string $group = null): self
    {
        if ('' === $route) {
            throw InvalidOutline::because(\sprintf('The destination "%s" has no route.', $id));
        }

        return new self(self::checked($id), self::title($id, $title), self::group($group), self::item()->withRoute($route, $parameters), false);
    }

    /**
     * An address, checked by `MenuItem::withUrl()`: on the site, or `https:`, `http:`, `mailto:` or `tel:`.
     */
    public static function url(string $id, string $title, string $url, ?string $group = null, bool $allowLocalhost = false): self
    {
        try {
            $target = self::item()->withUrl($url, $allowLocalhost);
        } catch (InvalidMenu $invalidMenu) {
            throw InvalidOutline::because(\sprintf('The address of the destination "%s" is refused.', $id), previous: $invalidMenu);
        }

        return new self(self::checked($id), self::title($id, $title), self::group($group), $target, $allowLocalhost);
    }

    public static function isId(string $id): bool
    {
        return \strlen($id) <= self::MAX_ID && 1 === preg_match('~^[A-Za-z0-9][A-Za-z0-9_.:/@-]*$~D', $id);
    }

    /**
     * The item, leading here.
     */
    public function applyTo(MenuItem $item): MenuItem
    {
        return null === $this->target->route
            ? $item->withUrl($this->target->url ?? '', $this->allowLocalhost)
            : $item->withRoute($this->target->route, $this->target->routeParameters);
    }

    /**
     * Whether an item leads here too.
     */
    public function isTargetOf(MenuItem $item): bool
    {
        if (null === $this->target->route) {
            return $item->url === $this->target->url;
        }

        return $item->route === $this->target->route && $this->texts($item->routeParameters) === $this->texts($this->target->routeParameters);
    }

    /**
     * Parameters as a URL holds them, whatever their order.
     *
     * @param array<string, scalar> $parameters
     *
     * @return array<string, string>
     */
    private function texts(array $parameters): array
    {
        ksort($parameters);

        return array_map(strval(...), $parameters);
    }

    private static function item(): MenuItem
    {
        return MenuItem::of('destination', 'destination');
    }

    private static function checked(string $id): string
    {
        return self::isId($id) ? $id : throw InvalidOutline::because(\sprintf('The identifier of a destination is up to %d letters, digits and "_", ".", ":", "/", "@", "-".', self::MAX_ID));
    }

    private static function title(string $id, string $title): string
    {
        $clean = mb_substr(PlainText::of($title), 0, OutlineEntry::MAX_LABEL, 'UTF-8');

        return '' !== $clean ? $clean : throw InvalidOutline::because(\sprintf('The destination "%s" has no title.', $id));
    }

    private static function group(?string $group): ?string
    {
        $clean = mb_substr(PlainText::of($group ?? ''), 0, OutlineEntry::MAX_LABEL, 'UTF-8');

        return '' === $clean ? null : $clean;
    }
}
