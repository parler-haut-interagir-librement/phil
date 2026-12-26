<?php

declare(strict_types=1);

namespace Phil\PodcastBundle\Application\Import;

use Phil\PodcastBundle\Domain\Enum\Refusal;

/**
 * An item of another feed that cannot become an episode here, and why.
 */
final readonly class SkippedItem
{
    /**
     * @param string $title its title, on one line; empty when it has none
     */
    public function __construct(
        public string $title,
        public Refusal $refusal,
    ) {
    }
}
