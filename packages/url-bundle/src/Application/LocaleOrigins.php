<?php

declare(strict_types=1);

namespace Phil\UrlBundle\Application;

use InvalidArgumentException;
use Phil\Url\Url;

/**
 * The origin of each language of a site with a domain per language — `https://exemple.ca` in French,
 * `https://example.ca` in English —, for the canonical address of a page and its alternates: a page reached on the
 * French domain names its English version on the English domain, never on the domain it was served from.
 */
final readonly class LocaleOrigins
{
    /** @var array<string, Url> by locale */
    private array $origins;

    /**
     * @param array<string, string> $origins        by locale, `fr` or `fr_CA`: `phil_url.locale_origins`
     * @param bool                  $allowLocalhost as for `Url::fromString()`
     *
     * @throws InvalidArgumentException when an origin has a path, a query or a fragment
     */
    public function __construct(array $origins, private bool $allowLocalhost = false)
    {
        $byLocale = [];

        foreach ($origins as $locale => $origin) {
            $url = Url::fromString($origin, $allowLocalhost);

            if ('/' !== $url->path || null !== $url->query || null !== $url->fragment) {
                throw new InvalidArgumentException(\sprintf('The origin of the locale "%s" is a scheme and a host alone, with the port if any.', $locale));
            }

            $byLocale[$locale] = $url;
        }

        $this->origins = $byLocale;
    }

    /**
     * The canonical address of a page in a language: its path — or the path of an address on any domain — on the
     * origin of that language, without tracking parameters nor fragment. A locale without an origin of its own,
     * `fr_CA`, takes its language's, `fr`; `null` when neither has one.
     *
     * @param string $page the path of the page in that language, `/en/sheets/42`, or its address
     */
    public function canonical(string $page, string $locale): ?Url
    {
        $origin = $this->origin($locale);

        if (!$origin instanceof Url) {
            return null;
        }

        $url = $origin->resolve($page, $this->allowLocalhost);
        $url = $origin->resolve($url->path.(null === $url->query ? '' : '?'.$url->query), $this->allowLocalhost);

        return $url->withoutTracking();
    }

    public function origin(string $locale): ?Url
    {
        return $this->origins[$locale] ?? $this->origins[explode('_', str_replace('-', '_', $locale))[0]] ?? null;
    }
}
