<?php

declare(strict_types=1);

namespace Phil\GlossaryBundle\Application\Rendering;

use Phil\Url\Exception\UrlException;
use Phil\Url\Url;

/**
 * The addresses a term may link to: a path of the site (`/glossary#isbn`, never `//host`), a fragment of the page
 * (`#isbn`), or an absolute `http` or `https` address read by `phil/url`. Anything else — `javascript:`, a `data:`
 * address, a path holding white space or a backslash — is no address.
 */
final readonly class LinkTarget
{
    public static function safe(?string $url): ?string
    {
        if (null === $url || '' === $url || 1 === preg_match('~[\s\\\\\x00-\x1F\x7F]~', $url)) {
            return null;
        }

        if (str_starts_with($url, '#') || (str_starts_with($url, '/') && !str_starts_with($url, '//'))) {
            return $url;
        }

        try {
            return Url::fromString($url)->toString();
        } catch (UrlException) {
            return null;
        }
    }
}
