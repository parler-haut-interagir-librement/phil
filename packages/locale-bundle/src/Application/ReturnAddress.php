<?php

declare(strict_types=1);

namespace Phil\LocaleBundle\Application;

use Symfony\Component\HttpFoundation\Request;
use Uri\WhatWg\Url;

/**
 * Where a visitor goes once they chose a language: the page the form names, when it is one of the site.
 */
final readonly class ReturnAddress
{
    private const int MAX_LENGTH = 4096;

    public function __construct(
        private SiteLocales $locales,
    ) {
    }

    /**
     * The target when it is a path, or an address with the scheme and the port of the request on its host or on the host
     * of a language; the home page otherwise.
     *
     * A path that starts with `//` or `/\` would leave the site, as browsers read both as another host, and a control
     * character could split the `Location` header.
     */
    public function of(string $target, Request $request): string
    {
        $home = $request->getBaseUrl().'/';

        if (\strlen($target) > self::MAX_LENGTH) {
            return $home;
        }

        if (1 === preg_match('#^/(?![/\\\\])[^\x00-\x1F\x7F]*$#D', $target)) {
            return $target;
        }

        $url = Url::parse($target);

        if (!$url instanceof Url || !$this->isOfTheSite($url, $request)) {
            return $home;
        }

        return $url->toAsciiString();
    }

    private function isOfTheSite(Url $url, Request $request): bool
    {
        $host = $url->getAsciiHost();
        $usual = $request->isSecure() ? 443 : 80;

        return $url->getScheme() === $request->getScheme()
            && null !== $host
            && ($host === $request->getHost() || $this->locales->onHost($host) instanceof ServedLocale)
            && ($url->getPort() ?? $usual) === (int) ($request->getPort() ?? $usual)
            && \in_array($url->getUsername(), [null, ''], true)
            && \in_array($url->getPassword(), [null, ''], true);
    }
}
