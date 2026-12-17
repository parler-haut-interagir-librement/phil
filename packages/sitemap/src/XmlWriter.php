<?php

declare(strict_types=1);

namespace Phil\Sitemap;

use DateTimeImmutable;

/**
 * The XML of a sitemap: a `urlset` of pages, with their alternates and images, and the `sitemapindex` of the files.
 */
final class XmlWriter
{
    private const string HEADER = '<?xml version="1.0" encoding="UTF-8"?>'."\n";

    /** What a file of pages holds besides its pages: the bytes `Sitemap::files()` counts on top of theirs. */
    public const string URLSET_START = self::HEADER.'<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9" xmlns:xhtml="http://www.w3.org/1999/xhtml" xmlns:image="http://www.google.com/schemas/sitemap-image/1.1">'."\n";

    public const string URLSET_END = '</urlset>'."\n";

    /**
     * @param list<Url> $urls
     */
    public static function urlset(array $urls): string
    {
        return self::URLSET_START.implode('', array_map(self::url(...), $urls)).self::URLSET_END;
    }

    /**
     * The `<url>` element of a page, as `urlset()` writes it. Its `<lastmod>` keeps the offset of its date: a page
     * changed at 9:15 in Toronto in winter is `09:15:00-05:00`, the same instant as `14:15:00+00:00`.
     */
    public static function url(Url $url): string
    {
        $xml = '  <url>'."\n".'    <loc>'.self::text($url->loc).'</loc>'."\n";

        if ($url->lastmod instanceof DateTimeImmutable) {
            $xml .= '    <lastmod>'.$url->lastmod->format(\DATE_ATOM).'</lastmod>'."\n";
        }

        if ($url->changefreq instanceof ChangeFrequency) {
            $xml .= '    <changefreq>'.$url->changefreq->value.'</changefreq>'."\n";
        }

        if (null !== $url->priority) {
            $xml .= '    <priority>'.\sprintf('%.1F', $url->priority).'</priority>'."\n";
        }

        foreach ($url->alternates as $alternate) {
            $xml .= \sprintf('    <xhtml:link rel="alternate" hreflang="%s" href="%s"/>', $alternate->hreflang, self::text($alternate->href))."\n";
        }

        foreach ($url->images as $image) {
            $xml .= '    <image:image><image:loc>'.self::text($image->loc).'</image:loc></image:image>'."\n";
        }

        return $xml.'  </url>'."\n";
    }

    /**
     * @param array<string, list<Url>> $files          the pages of each file, by the address the file is served at
     * @param bool                     $allowLocalhost whether those addresses may be on `localhost` or under
     *                                                 `.localhost`, in development and tests
     */
    public static function index(array $files, bool $allowLocalhost = false): string
    {
        $xml = self::HEADER.'<sitemapindex xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">'."\n";

        foreach ($files as $loc => $urls) {
            $xml .= '  <sitemap>'."\n".'    <loc>'.self::text(Location::check($loc, 'A sitemap file', $allowLocalhost)).'</loc>'."\n";
            $lastmod = self::lastModified($urls);

            if ($lastmod instanceof DateTimeImmutable) {
                $xml .= '    <lastmod>'.$lastmod->format(\DATE_ATOM).'</lastmod>'."\n";
            }

            $xml .= '  </sitemap>'."\n";
        }

        return $xml.'</sitemapindex>'."\n";
    }

    /**
     * @param list<Url> $urls
     */
    private static function lastModified(array $urls): ?DateTimeImmutable
    {
        return max([null, ...array_map(static fn (Url $url): ?DateTimeImmutable => $url->lastmod, $urls)]);
    }

    private static function text(string $text): string
    {
        return htmlspecialchars($text, \ENT_XML1 | \ENT_QUOTES, 'UTF-8');
    }
}
