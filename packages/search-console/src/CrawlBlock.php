<?php

declare(strict_types=1);

namespace Phil\SearchConsole;

/**
 * The rule that keeps a page out of Google's index, as an inspection reports it.
 */
enum CrawlBlock: string
{
    /** A `Disallow` of the site's robots.txt: Google does not read the page. */
    case RobotsTxt = 'robots.txt';

    /** A `noindex` in the page's `<meta name="robots">`: Google reads the page and leaves it out. */
    case MetaTag = 'meta robots';

    /** A `noindex` in the page's `X-Robots-Tag` header. */
    case HttpHeader = 'X-Robots-Tag';

    /**
     * What an administrator reads: the rule, and where to change it.
     */
    public function explain(): string
    {
        return match ($this) {
            self::RobotsTxt => "The site's robots.txt disallows the page: Google does not crawl it. Remove the Disallow rule that matches its path.",
            self::MetaTag => 'The page\'s <meta name="robots"> says noindex: Google crawls it and leaves it out. Remove noindex from the tag.',
            self::HttpHeader => "The page's X-Robots-Tag header says noindex: Google crawls it and leaves it out. Remove noindex from the header.",
        };
    }
}
