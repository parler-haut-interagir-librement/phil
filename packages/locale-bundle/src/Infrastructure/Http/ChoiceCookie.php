<?php

declare(strict_types=1);

namespace Phil\LocaleBundle\Infrastructure\Http;

use Phil\LocaleDimensions\Locale;
use Symfony\Component\HttpFoundation\Cookie;
use Symfony\Component\HttpFoundation\Request;

/**
 * The language a visitor chose, in their browser. It is written only when they use the switcher, and holds the locale
 * alone.
 */
final readonly class ChoiceCookie
{
    /**
     * @param string|null $domain the domain that shares the choice with its subdomains; the host alone when null
     */
    public function __construct(
        private string $name,
        private int $days,
        private ?string $domain = null,
    ) {
    }

    public function read(Request $request): ?string
    {
        // Not `get()`, which answers a cookie written as an array with an error.
        $value = $request->cookies->all()[$this->name] ?? null;

        return \is_string($value) ? $value : null;
    }

    public function write(Locale $locale, Request $request): Cookie
    {
        return new Cookie($this->name, $locale->value, \sprintf('+%d days', $this->days), '/', $this->domain, $request->isSecure(), true, false, Cookie::SAMESITE_LAX);
    }
}
