<?php

declare(strict_types=1);

namespace Phil\ClassifiedsBundle\Application;

use Phil\ClassifiedsBundle\Domain\Description;
use Phil\ClassifiedsBundle\Domain\Hours;
use Phil\ClassifiedsBundle\Domain\Price;
use Phil\Listings\Location;
use Phil\Listings\Title;

/**
 * What an author writes in an ad, checked against the site when it is saved. The photos are added on their own, by
 * {@see AdPhotos}.
 */
final readonly class AdContent
{
    /**
     * @param array<string, list<string>|int|bool> $fields     the fields of the category, by their key: the keys of the
     *                                                         choices made, a whole number, or yes or no
     * @param Location                             $location   an area, with the exact place for who the author accepts;
     *                                                         online for what is only sent by mail
     * @param string|null                          $eventId    the event where it changes hands
     * @param list<Hours>                          $eventHours when the author is there
     * @param int|null                             $minimumAge the youngest age that may answer; the category may ask
     *                                                         for an older one
     * @param list<string>                         $places     the keys of the public places of the site where the author
     *                                                         agrees to meet; everyone reads them
     */
    public function __construct(
        public Title $title,
        public string $category,
        public Description $description,
        public Price $price,
        public Location $location,
        public array $fields = [],
        public ?string $eventId = null,
        public array $eventHours = [],
        public ?int $minimumAge = null,
        public array $places = [],
    ) {
    }
}
