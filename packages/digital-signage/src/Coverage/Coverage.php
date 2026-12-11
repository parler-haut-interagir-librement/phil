<?php

declare(strict_types=1);

namespace Phil\DigitalSignage\Coverage;

/**
 * The coverage of the posts at one instant: those under way, and those that lack volunteers among them and the posts
 * about to start.
 */
final readonly class Coverage
{
    /**
     * @param list<Post> $underWay by start, then title
     * @param list<Post> $missing  critical first, then by start and title
     */
    public function __construct(
        public array $underWay,
        public array $missing,
    ) {
    }

    public function missingPlaces(): int
    {
        return array_sum(array_map(static fn (Post $post): int => $post->missing(), $this->missing));
    }
}
