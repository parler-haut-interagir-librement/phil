<?php

declare(strict_types=1);

namespace Phil\GalleryBundle\Tests\Fixture;

use Override;
use Phil\GalleryBundle\Application\Contract\PhotoTerms;

final class Terms implements PhotoTerms
{
    /** @var list<array{list<string>, list<string>}> */
    public array $asked = [];

    /**
     * @param list<string> $photos
     */
    public function __construct(
        public array $photos = [],
    ) {
    }

    #[Override]
    public function photosWith(array $tags, array $categories): array
    {
        $this->asked[] = [$tags, $categories];

        return $this->photos;
    }
}
