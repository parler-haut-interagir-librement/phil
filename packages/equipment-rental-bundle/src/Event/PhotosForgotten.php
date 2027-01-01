<?php

declare(strict_types=1);

namespace Phil\EquipmentRentalBundle\Event;

/**
 * The rentals no longer name these photos: the application deletes the files.
 */
final readonly class PhotosForgotten
{
    /**
     * @param non-empty-list<string> $photos their identifiers, as the application gave them
     */
    public function __construct(
        public array $photos,
    ) {
    }
}
