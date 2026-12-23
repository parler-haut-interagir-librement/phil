<?php

declare(strict_types=1);

namespace Phil\RoadmapBundle\Domain\Exception;

use RuntimeException;

/**
 * No roadmap item has the identifier given.
 */
final class RoadmapItemNotFound extends RuntimeException implements RoadmapExceptionInterface
{
    public static function of(string $id): self
    {
        return new self(\sprintf('No roadmap item "%s".', mb_scrub(mb_substr($id, 0, 40))));
    }
}
