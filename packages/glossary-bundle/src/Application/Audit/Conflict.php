<?php

declare(strict_types=1);

namespace Phil\GlossaryBundle\Application\Audit;

/**
 * A spelling two or more terms get in each other's way over, with the slugs of those terms.
 */
final readonly class Conflict
{
    /**
     * @param non-empty-list<string> $slugs in byte order
     */
    public function __construct(
        public string $spelling,
        public ConflictKind $kind,
        public array $slugs,
    ) {
    }
}
