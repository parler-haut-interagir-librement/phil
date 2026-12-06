<?php

declare(strict_types=1);

namespace Phil\WikiBundle\Domain\ValueObject;

/**
 * A title that pages of a wiki link to while no page holds it: its slug, the title as first written, and how many pages
 * link to it.
 */
final readonly class WantedPage
{
    public function __construct(
        public string $slug,
        public string $title,
        public int $links,
    ) {
    }
}
