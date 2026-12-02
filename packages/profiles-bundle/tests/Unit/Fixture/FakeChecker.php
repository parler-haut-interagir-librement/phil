<?php

declare(strict_types=1);

namespace Phil\ProfilesBundle\Tests\Unit\Fixture;

use Closure;
use Override;
use Phil\ProfilesBundle\Application\Contract\LinkCheckerInterface;
use Phil\ProfilesBundle\Infrastructure\Html\RelMe;
use Phil\Url\Url;

/**
 * Reads the HTML given for each address, none for the others; runs a callback on each check.
 */
final class FakeChecker implements LinkCheckerInterface
{
    /** @var list<string> */
    public array $fetched = [];

    /**
     * @param array<string, string> $pages
     */
    public function __construct(
        private readonly array $pages,
        private readonly ?Closure $onFetch = null,
    ) {
    }

    #[Override]
    public function linksBack(Url $page, Url $target): bool
    {
        $this->fetched[] = $page->toString();

        if ($this->onFetch instanceof Closure) {
            ($this->onFetch)($page);
        }

        $html = $this->pages[$page->toString()] ?? null;

        return null !== $html && RelMe::linksBack($html, $page, $target);
    }
}
