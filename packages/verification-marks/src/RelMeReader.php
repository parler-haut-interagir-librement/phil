<?php

declare(strict_types=1);

namespace Phil\VerificationMarks;

use Dom\HTMLDocument;
use Uri\WhatWg\Url;

/**
 * Finds, in the page of a site, a `rel="me"` link back to a profile, as Mastodon and IndieWeb sites do: an `<a>` or a
 * `<link>` whose `rel` holds the token `me` and whose `href`, resolved against the page, is the profile.
 *
 * The page is read by the HTML parser of PHP, without network access; only its first `MAX_HTML_BYTES` bytes and its
 * first `MAX_LINKS` links marked `me` are read. Fetching the page, following its redirects and refusing private
 * networks belong to the application's HTTP client.
 */
final readonly class RelMeReader
{
    public const int MAX_HTML_BYTES = 1048576;

    public const int MAX_LINKS = 100;

    /**
     * @param string $html       the page served at the site address
     * @param string $siteUrl    the address the page was fetched from, which relative links are resolved against
     * @param string $profileUrl the profile the link must point back to
     */
    public function linksBack(string $html, string $siteUrl, string $profileUrl): bool
    {
        $base = Url::parse($siteUrl);
        $profile = WebAddress::normalize($profileUrl);

        if (!$base instanceof Url || null === $profile) {
            return false;
        }

        $document = HTMLDocument::createFromString(substr($html, 0, self::MAX_HTML_BYTES), \LIBXML_NOERROR, 'UTF-8');
        $links = 0;

        foreach ($document->querySelectorAll('a[rel][href], link[rel][href]') as $element) {
            $tokens = preg_split('/[\t\n\f\r ]+/', strtolower((string) $element->getAttribute('rel')), -1, \PREG_SPLIT_NO_EMPTY);

            if (!\in_array('me', (array) $tokens, true)) {
                continue;
            }

            if (++$links > self::MAX_LINKS) {
                return false;
            }

            if (WebAddress::normalize((string) $element->getAttribute('href'), $base) === $profile) {
                return true;
            }
        }

        return false;
    }
}
