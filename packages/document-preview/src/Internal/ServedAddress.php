<?php

declare(strict_types=1);

namespace Phil\DocumentPreview\Internal;

use Phil\DocumentPreview\Exception\InvalidDocument;

/**
 * @internal the rule every address written into the page follows: a document's, its converted PDF's, a page image's
 */
final class ServedAddress
{
    /**
     * @throws InvalidDocument with an address that is neither http(s) nor a path of the site, or that carries a fragment
     */
    public static function check(string $url, string $what): string
    {
        // Only these keep a `javascript:` or `data:` address, written by whoever uploads the document, out of the page.
        if (1 !== preg_match('~^(?:https?://[^/\s]|/(?![/\\\\]))~i', $url)) {
            throw InvalidDocument::because(\sprintf('%s is served at an http(s) address or a path of the site; got "%s".', $what, $url));
        }
        if (str_contains($url, '#')) {
            throw InvalidDocument::because(\sprintf('The preview writes the fragment of an address, so %s has none; got "%s".', lcfirst($what), $url));
        }

        return $url;
    }
}
