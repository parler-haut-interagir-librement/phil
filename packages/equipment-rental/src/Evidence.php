<?php

declare(strict_types=1);

namespace Phil\EquipmentRental;

use Phil\EquipmentRental\Exception\InvalidRental;
use Phil\Stockroom\Text;

/**
 * What was seen of a piece when it left or came back: a note, and photos named by the identifiers the application
 * gives them. The library stores no file.
 */
final readonly class Evidence
{
    /** The most photos of one piece at one moment. */
    public const int MAX_PHOTOS = 20;

    public ?string $note;

    /**
     * @param list<string> $photos the identifiers of the photos
     *
     * @throws InvalidRental when the note or a photo is not one, or the photos are too many
     */
    public function __construct(
        ?string $note = null,
        public array $photos = [],
    ) {
        $this->note = null === $note ? null : Field::text($note, 'note on a piece', Text::NOTE);

        if (\count($photos) > self::MAX_PHOTOS) {
            throw InvalidRental::because(\sprintf('A piece has at most %d photos each time.', self::MAX_PHOTOS));
        }

        foreach ($photos as $photo) {
            Field::identifier($photo, 'photo of a piece');
        }
    }
}
