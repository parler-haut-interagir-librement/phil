<?php

declare(strict_types=1);

namespace Phil\BookmarksBundle\Application;

use DateTimeImmutable;
use Phil\BookmarksBundle\Domain\ValueObject\Target;

/**
 * One bookmark of a shared list: its target, its label and when it was kept.
 */
final readonly class SharedBookmark
{
    public function __construct(
        public Target $target,
        public string $label,
        public DateTimeImmutable $createdAt,
    ) {
    }
}
