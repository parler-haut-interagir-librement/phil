<?php

declare(strict_types=1);

namespace Phil\SeoCheck\Rule;

use Override;
use Phil\SeoCheck\CheckedPage;
use Phil\SeoCheck\Contract\SeoRule;
use Phil\SeoCheck\Finding;
use Phil\SeoCheck\Markup\Address;
use Phil\SeoCheck\Message;
use Phil\SeoCheck\Severity;

/**
 * An address that repeats a filter — the same parameter with the same value twice, `?genre=jdr&genre=jdr` — shows the
 * results of a page reached already: crawlers would explore duplicates without end. Google asks faceted navigation to
 * answer such an address with 404; a rendering that answers it with a success is an error, a link of the page leading
 * to one a warning.
 *
 * `filter[genre][]` and `filter[genre][0]` are one parameter, as PHP reads them.
 */
final readonly class RepeatedFilters implements SeoRule
{
    public const string NAME = 'repeated-filters';

    #[Override]
    public function name(): string
    {
        return self::NAME;
    }

    #[Override]
    public function check(CheckedPage $page): iterable
    {
        foreach ($page->renderings as $rendering) {
            $repeated = self::repeated($rendering->page->url->query);

            if (null !== $repeated && $rendering->page->status < 300) {
                $path = Excerpt::path($rendering->page->url);

                yield new Finding(self::NAME, Severity::Error, new Message('repeated-filters.address', ['status' => $rendering->page->status, 'path' => $path, 'filter' => Excerpt::of($repeated)]), $path);
            }
        }

        $primary = $page->primary();

        foreach ($primary->markup->links as $link) {
            if (null === $link->href) {
                continue;
            }

            $repeated = self::repeated(Address::resolve($link->href, $primary->page->url)?->query);

            if (null !== $repeated) {
                yield new Finding(self::NAME, Severity::Warning, new Message('repeated-filters.link', ['href' => Excerpt::of($link->href), 'text' => Excerpt::of($link->text), 'filter' => Excerpt::of($repeated)]), Excerpt::of($link->href));
            }
        }
    }

    /**
     * The first parameter of a query string given twice with the same value, as `name=value` decoded; null when none
     * is.
     */
    public static function repeated(?string $query): ?string
    {
        $seen = [];

        foreach (explode('&', $query ?? '') as $pair) {
            if ('' === $pair) {
                continue;
            }

            [$name, $value] = [...explode('=', $pair, 2), ''];
            $parameter = preg_replace('/\[\d*\]$/D', '', urldecode($name)).'='.urldecode($value);

            if (\in_array($parameter, $seen, true)) {
                return $parameter;
            }

            $seen[] = $parameter;
        }

        return null;
    }
}
