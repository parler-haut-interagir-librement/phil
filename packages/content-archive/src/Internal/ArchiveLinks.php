<?php

declare(strict_types=1);

namespace Phil\ContentArchive\Internal;

use Phil\ContentTransfer\Item;
use Phil\ContentTransfer\Origin;

/**
 * The addresses of the items of an archive, and the files that hold them: a Markdown file links to the file of an item
 * beside it, and what is read from it links to the address of the item with that identifier.
 *
 * @internal
 */
final readonly class ArchiveLinks
{
    /** From the folder of a Markdown file to the root of the archive. */
    private const string ROOT = '../../';

    /**
     * @var array<string, string> the file of each address, by its key
     */
    private array $paths;

    /**
     * @param array<string, Item> $items by the name of their file: the Markdown one, or the media one
     */
    public function __construct(
        private Origin $origin,
        private array $items,
    ) {
        $paths = [];

        foreach ($items as $path => $item) {
            $key = null === $item->url ? null : $origin->keyOf($item->url);

            if (null !== $key) {
                $paths[$key] = $path;
            }
        }

        $this->paths = $paths;
    }

    /**
     * The address of the file of an item of the archive, the query and the fragment kept; any other as it is.
     */
    public function toFile(string $url): string
    {
        $end = strcspn($url, '?#');
        $key = $this->origin->keyOf(substr($url, 0, $end));
        $path = null === $key ? null : $this->paths[$key] ?? null;

        return null === $path ? $url : self::ROOT.$path.substr($url, $end);
    }

    /**
     * The item an address of a Markdown file points to; null when it points to none.
     *
     * @param string $from the name of the Markdown file
     */
    public function itemAt(string $url, string $from): ?Item
    {
        return $this->items[self::resolve(\dirname($from), rawurldecode(substr($url, 0, strcspn($url, '?#'))))] ?? null;
    }

    /**
     * Whether an address points to a file, and not to a page of a site or to a place in the same text.
     */
    public static function isFile(string $url): bool
    {
        return 1 === preg_match('~^(?![a-z][a-z0-9+.-]*:|[/?#])[^?#]*(?:\.md|(?:^|/)media/[^?#]+)(?:[?#]|$)~Di', $url);
    }

    private static function resolve(string $folder, string $path): string
    {
        $segments = [];

        foreach (explode('/', $folder.'/'.$path) as $segment) {
            match ($segment) {
                '', '.' => null,
                '..' => array_pop($segments),
                default => $segments[] = $segment,
            };
        }

        return implode('/', $segments);
    }
}
