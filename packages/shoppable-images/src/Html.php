<?php

declare(strict_types=1);

namespace Phil\ShoppableImages;

use Phil\ShoppableImages\Exception\InvalidShoppableImage;

/**
 * What the renderers of the package share: escaping, and the checks of what they write unescaped or in an address.
 *
 * @internal
 */
final readonly class Html
{
    public static function escape(string $text): string
    {
        return htmlspecialchars($text, \ENT_QUOTES | \ENT_SUBSTITUTE | \ENT_HTML5, 'UTF-8');
    }

    /**
     * @throws InvalidShoppableImage with an id that is not a letter followed by letters, digits, `-` or `_`
     */
    public static function checkId(string $id): void
    {
        if (1 !== preg_match('/^[A-Za-z][A-Za-z0-9_-]*$/D', $id)) {
            throw InvalidShoppableImage::because(\sprintf('The id of a shoppable image is a letter followed by letters, digits, "-" or "_"; got "%s".', $id));
        }
    }

    /**
     * @throws InvalidShoppableImage without a source, a text alternative or a size
     */
    public static function checkImage(string $source, string $alternative, int $width, int $height): void
    {
        if ('' === trim($source)) {
            throw InvalidShoppableImage::because('A shoppable image has a source.');
        }
        if ('' === trim($alternative)) {
            throw InvalidShoppableImage::because('A shoppable image shows products: it has a text alternative.');
        }
        if ($width < 1 || $height < 1) {
            throw InvalidShoppableImage::because(\sprintf('A shoppable image has a width and a height; got %d × %d.', $width, $height));
        }
    }

    /**
     * Whether an address is a path of the site. A browser drops tabs and line breaks before it reads an address, so
     * `/`, a tab, then `/evil.example` would lead to another site: control characters are refused.
     */
    public static function isPath(string $url): bool
    {
        return 1 === preg_match('~^/(?![/\\\\])[^\x00-\x1F\x7F]*$~D', $url);
    }

    public static function isHttp(string $url): bool
    {
        return 1 === preg_match('~^https?://[^/\s\\\\][^\x00-\x1F\x7F]*$~Di', $url);
    }
}
