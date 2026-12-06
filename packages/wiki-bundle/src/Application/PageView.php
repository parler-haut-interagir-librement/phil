<?php

declare(strict_types=1);

namespace Phil\WikiBundle\Application;

use Phil\WikiBundle\Domain\Model\Page;
use Phil\WikiBundle\Domain\Model\Revision;

/**
 * A page as a reader opens it: the page, its latest revision, its level name when the application names its depth,
 * and the slug the reader asked for when it redirected to the page.
 */
final readonly class PageView
{
    public function __construct(
        public Page $page,
        public Revision $revision,
        public ?string $level = null,
        public ?string $redirectedFrom = null,
    ) {
    }
}
