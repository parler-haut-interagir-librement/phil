<?php

declare(strict_types=1);

namespace Phil\GalleryBundle\Tests\Fixture;

use Override;
use Phil\GalleryBundle\Application\Contract\ContributionScreen;
use Phil\GalleryBundle\Domain\Model\Photo;

/**
 * A screen that admits or refuses every contribution, and records what it read.
 */
final class Screen implements ContributionScreen
{
    /** @var list<array{Photo, string}> */
    public array $screened = [];

    /** @var list<?string> */
    public array $captions = [];

    public function __construct(
        private readonly bool $admits,
    ) {
    }

    #[Override]
    public function admits(Photo $photo, string $member): bool
    {
        $this->screened[] = [$photo, $member];
        $this->captions[] = $photo->caption();

        return $this->admits;
    }
}
