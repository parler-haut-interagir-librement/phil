<?php

declare(strict_types=1);

namespace Phil\LandingPages;

use Phil\LandingPages\Exception\InvalidLandingPage;

/**
 * The address of a link or an image, kept to what cannot run code in the visitor's browser: a path of the site, an
 * anchor of the page, or an http, https, mailto or tel address. javascript: and data: never pass.
 *
 * @internal
 */
final class Href
{
    private const array LINK_SCHEMES = ['http', 'https', 'mailto', 'tel'];

    private const array IMAGE_SCHEMES = ['http', 'https'];

    /**
     * @throws InvalidLandingPage
     */
    public static function link(string $href, string $what): string
    {
        if (str_starts_with($href, '#') && \strlen($href) > 1 && self::isClean($href)) {
            return $href;
        }

        return self::check($href, $what, self::LINK_SCHEMES);
    }

    /**
     * @throws InvalidLandingPage
     */
    public static function image(string $src, string $what): string
    {
        return self::check($src, $what, self::IMAGE_SCHEMES);
    }

    /**
     * @param list<string> $schemes
     *
     * @throws InvalidLandingPage
     */
    private static function check(string $href, string $what, array $schemes): string
    {
        if (!self::isClean($href)) {
            throw InvalidLandingPage::because(\sprintf('%s holds no space or control character.', $what));
        }

        // "//host" is another site's address that keeps the visitor's scheme, and so is "/\host": the URL standard reads a
        // backslash as a slash in an http address. Only a path of this site starts with "/".
        if (str_starts_with($href, '/') && 1 !== preg_match('#^/[/\\\\]#', $href)) {
            return $href;
        }

        if (1 !== preg_match('/^([a-z][a-z0-9+.-]*):/i', $href, $match) || !\in_array(strtolower($match[1]), $schemes, true)) {
            throw InvalidLandingPage::because(\sprintf('%s is a path of the site or an address in %s.', $what, implode(', ', $schemes)));
        }

        if (\in_array(strtolower($match[1]), ['http', 'https'], true) && 1 !== preg_match('#^[a-z]+://[^/?\#@]+(?:[/?\#]|$)#i', $href)) {
            // An address with a user part reads as another host to the visitor: "https://bank.example@evil.example".
            throw InvalidLandingPage::because(\sprintf('%s names its host, without a user part.', $what));
        }

        return $href;
    }

    private static function isClean(string $href): bool
    {
        return 1 === preg_match('/^[\x21-\x7E\x80-\xFF]+$/', $href) && 1 === preg_match('//u', $href);
    }
}
