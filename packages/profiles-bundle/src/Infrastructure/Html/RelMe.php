<?php

declare(strict_types=1);

namespace Phil\ProfilesBundle\Infrastructure\Html;

use Dom\Element;
use Dom\HTMLDocument;
use Phil\SafeHttp\HtmlGuard;
use Phil\Url\Exception\InvalidUrl;
use Phil\Url\Url;
use Uri\WhatWg\Url as WhatWgUrl;

/**
 * Reads the `rel="me"` links of a page, as a browser parses its HTML: the `<a>` and `<link>` elements whose `rel` holds
 * the token `me`, their `href` resolved against the page's address. A link that does not read as a web address on a
 * public host is skipped.
 *
 * Bounded: the HTML is read up to 512 KiB, and at most 500 such links are kept. A page whose tree would take too much
 * memory or time, as HtmlGuard says, has none.
 */
final class RelMe
{
    public const int MAX_BYTES = 512 * 1024;

    public const int MAX_LINKS = 500;

    private function __construct()
    {
    }

    /**
     * Whether the page links back to the address given by a `rel="me"` link.
     */
    public static function linksBack(string $html, Url $page, Url $target): bool
    {
        return array_any(self::links($html, $page), static fn (Url $link): bool => $link->equals($target));
    }

    /**
     * The page's `rel="me"` links, in the order of the document, without duplicates.
     *
     * @return list<Url>
     */
    public static function links(string $html, Url $page): array
    {
        $html = substr($html, 0, self::MAX_BYTES);

        if (!HtmlGuard::accepts($html)) {
            return [];
        }

        $document = HTMLDocument::createFromString($html, \LIBXML_NOERROR, 'UTF-8');
        $base = WhatWgUrl::parse($page->toString());
        $links = [];

        foreach ($document->querySelectorAll('a[href][rel], link[href][rel]') as $element) {
            if (\count($links) >= self::MAX_LINKS) {
                break;
            }

            $url = self::linkOf($element, $base);

            if ($url instanceof Url) {
                $links[$url->toString()] = $url;
            }
        }

        return array_values($links);
    }

    private static function linkOf(Element $element, ?WhatWgUrl $base): ?Url
    {
        $tokens = preg_split('/[\t\n\f\r ]+/', strtolower((string) $element->getAttribute('rel')), -1, \PREG_SPLIT_NO_EMPTY);

        if (!\is_array($tokens) || !\in_array('me', $tokens, true)) {
            return null;
        }

        $resolved = WhatWgUrl::parse((string) $element->getAttribute('href'), $base);

        if (!$resolved instanceof WhatWgUrl) {
            return null;
        }

        try {
            return Url::fromString($resolved->toAsciiString());
        } catch (InvalidUrl) {
            return null;
        }
    }
}
