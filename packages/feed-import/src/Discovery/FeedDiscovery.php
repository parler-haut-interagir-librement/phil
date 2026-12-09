<?php

declare(strict_types=1);

namespace Phil\FeedImport\Discovery;

use Dom\HTMLDocument;
use Phil\FeedImport\Feed\FeedFormat;
use Phil\FeedImport\Feed\Links;
use Phil\Url\Url;

/**
 * The feeds an HTML page announces, by its `<link rel="alternate">` elements of type `application/rss+xml`,
 * `application/atom+xml` or `application/rdf+xml`, in the order of the page: their addresses resolved against the
 * page's `<base href>`, then its own address, and kept only when they are public web addresses; each address once;
 * `MAX_FEEDS` at most. The page is only parsed, never run.
 */
final class FeedDiscovery
{
    public const int MAX_FEEDS = 20;

    public const int TITLE_CHARS = 200;

    private const array TYPES = [
        'application/rss+xml' => FeedFormat::Rss2,
        'application/atom+xml' => FeedFormat::Atom,
        'application/rdf+xml' => FeedFormat::Rss1,
    ];

    private function __construct()
    {
    }

    /**
     * @return list<DiscoveredFeed>
     */
    public static function in(string $html, Url $page): array
    {
        $document = HTMLDocument::createFromString($html, \LIBXML_NOERROR);
        $base = $page->toString();
        $declared = $document->querySelector('base[href]')?->getAttribute('href');
        $base = null === $declared ? $base : Links::resolve($declared, $base) ?? $base;
        $feeds = [];

        foreach ($document->querySelectorAll('link[rel][type][href]') as $link) {
            $relations = explode(' ', strtolower((string) preg_replace('/\s+/', ' ', (string) $link->getAttribute('rel'))));
            $format = self::TYPES[strtolower(trim((string) $link->getAttribute('type')))] ?? null;
            $url = Links::web($link->getAttribute('href'), $base);

            if (!\in_array('alternate', $relations, true) || null === $format || !$url instanceof Url || isset($feeds[$url->toString()])) {
                continue;
            }

            $title = trim((string) preg_replace('/\s+/u', ' ', (string) $link->getAttribute('title')));
            $feeds[$url->toString()] = new DiscoveredFeed($url, '' === $title ? null : mb_substr($title, 0, self::TITLE_CHARS), $format);
        }

        return \array_slice(array_values($feeds), 0, self::MAX_FEEDS);
    }
}
