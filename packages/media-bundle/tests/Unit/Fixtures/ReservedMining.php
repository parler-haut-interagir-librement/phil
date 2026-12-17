<?php

declare(strict_types=1);

namespace Phil\MediaBundle\Tests\Unit\Fixtures;

use Override;
use Phil\MediaBundle\Application\Contract\DeclaredDataMining;
use Phil\MediaBundle\Domain\Model\Media;

/**
 * A data mining reservation per medium, set by a test; it counts how often the constraints are read.
 */
final class ReservedMining implements DeclaredDataMining
{
    /** @var array<string, array{string, ?string}> */
    private array $terms = [];

    public int $constraintsRead = 0;

    public function reserve(Media $media, string $uri, ?string $constraints = null): void
    {
        $this->terms[$media->id] = [$uri, $constraints];
    }

    #[Override]
    public function uriOf(Media $media): ?string
    {
        return $this->terms[$media->id][0] ?? null;
    }

    #[Override]
    public function constraintsOf(Media $media): ?string
    {
        ++$this->constraintsRead;

        return $this->terms[$media->id][1] ?? null;
    }
}
