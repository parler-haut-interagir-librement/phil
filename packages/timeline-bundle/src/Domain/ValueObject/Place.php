<?php

declare(strict_types=1);

namespace Phil\TimelineBundle\Domain\ValueObject;

use Phil\TimelineBundle\Domain\Exception\InvalidTimeline;
use Phil\TimelineBundle\Domain\Rules;

/**
 * Where an entry happened: its identifier, which gathers the entries of the same place, its label, and its
 * coordinates when a map shows it.
 */
final readonly class Place
{
    public string $id;

    public string $label;

    public function __construct(string $id, string $label, public ?float $latitude = null, public ?float $longitude = null)
    {
        $this->id = Rules::id($id, 'a place');
        $this->label = Rules::text($label, Rules::MAX_TITLE_LENGTH, 'the label of a place');

        if (null === $latitude || null === $longitude) {
            if ($latitude !== $longitude) {
                throw InvalidTimeline::because('A place has both its latitude and its longitude, or neither.');
            }

            return;
        }

        if (!is_finite($latitude) || !is_finite($longitude) || abs($latitude) > 90.0 || abs($longitude) > 180.0) {
            throw InvalidTimeline::because('A latitude runs from -90 to 90, a longitude from -180 to 180.');
        }
    }

    public function isMapped(): bool
    {
        return null !== $this->latitude;
    }
}
