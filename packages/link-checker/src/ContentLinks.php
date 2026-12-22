<?php

declare(strict_types=1);

namespace Phil\LinkChecker;

use Phil\Url\Url;

/**
 * One content whose links are checked: its identifier in the application, the address of the page that shows it,
 * against which its relative links are resolved, and its HTML, a whole page or a fragment. `$sitemap` names the plan
 * of the site that listed the page, when the contents come from one: a report traces each broken link to it.
 */
final readonly class ContentLinks
{
    public function __construct(
        public string $id,
        public Url $page,
        public string $html,
        public ?Url $sitemap = null,
    ) {
    }
}
