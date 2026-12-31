<?php

declare(strict_types=1);

namespace Phil\DirectoryBundle\Infrastructure\OpeningHours;

use Override;
use Phil\DirectoryBundle\Application\Contract\GenreHours;
use Phil\DirectoryBundle\Domain\Exception\ListingRefused;
use Phil\OpeningHours\Exception\OpeningHoursException;
use Phil\OpeningHours\OpeningHours;
use Phil\OpeningHours\OpeningHoursArray;

/**
 * `GenreHours` on phil/opening-hours.
 */
final readonly class LibraryGenreHours implements GenreHours
{
    #[Override]
    public function stored(array $hours): array
    {
        return OpeningHoursArray::from($this->read($hours));
    }

    #[Override]
    public function read(array $hours): OpeningHours
    {
        try {
            return OpeningHoursArray::to($hours);
        } catch (OpeningHoursException $openingHoursException) {
            throw ListingRefused::because($openingHoursException->getMessage());
        }
    }
}
