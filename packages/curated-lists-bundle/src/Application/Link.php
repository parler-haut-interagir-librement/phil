<?php

declare(strict_types=1);

namespace Phil\CuratedListsBundle\Application;

use InvalidArgumentException;

/**
 * The addresses the application gives the pages to link: a path of the site or an http(s) address, so that no
 * `javascript:` address reaches a template.
 */
final class Link
{
    private function __construct()
    {
    }

    /**
     * @throws InvalidArgumentException when the address is neither
     */
    public static function check(string $url): string
    {
        if (1 !== preg_match('~^(?:/(?![/\\\\])|https?://)[^\s\p{C}\\\\]*$~Diu', $url)) {
            throw new InvalidArgumentException('A link of the lists\' pages is a path of the site, starting with one "/", or an http(s) address.');
        }

        return $url;
    }
}
