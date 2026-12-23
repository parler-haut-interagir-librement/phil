<?php

declare(strict_types=1);

namespace Phil\RoadmapBundle\Domain\Exception;

use InvalidArgumentException;

/**
 * A value given to the roadmap breaks its rules: a title too short, a board key with a space, a release address that
 * is not HTTPS.
 */
final class InvalidRoadmapItem extends InvalidArgumentException implements RoadmapExceptionInterface
{
    public static function because(string $reason): self
    {
        return new self($reason);
    }
}
