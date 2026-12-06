<?php

declare(strict_types=1);

namespace Phil\WikiBundle\Application;

use Phil\WikiBundle\Domain\Exception\InvalidWiki;
use Phil\WikiBundle\Domain\Model\Page;

/**
 * How deep the tree of a wiki goes, and the names the application gives to its first depths — a shelf, a book, a
 * chapter — when it gives any. A page deeper than the names has no level name; no page goes deeper than the most depth.
 */
final readonly class Levels
{
    /** The deepest any wiki may be configured. */
    public const int MAX_DEPTH = 32;

    public const int DEFAULT_DEPTH = 8;

    /**
     * @param list<string> $names    the name of each depth from the top, none by default
     * @param int          $maxDepth the deepest a page sits, 0 for a flat wiki
     */
    public function __construct(
        public array $names = [],
        public int $maxDepth = self::DEFAULT_DEPTH,
    ) {
        if ($maxDepth < 0 || $maxDepth > self::MAX_DEPTH) {
            throw InvalidWiki::because(\sprintf('The most depth of a wiki is 0 to %d.', self::MAX_DEPTH));
        }

        if (\count($names) > $maxDepth + 1 || [] !== array_filter($names, static fn (string $name): bool => '' === trim($name))) {
            throw InvalidWiki::because('The level names are a list of non-empty names, no more than the depths a page may sit at.');
        }
    }

    /** The name of the level of a page, or null when the application named none for its depth. */
    public function nameOf(Page $page): ?string
    {
        return $this->names[$page->depth()] ?? null;
    }

    public function allows(int $depth): bool
    {
        return $depth >= 0 && $depth <= $this->maxDepth;
    }
}
