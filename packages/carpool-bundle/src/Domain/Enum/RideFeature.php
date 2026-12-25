<?php

declare(strict_types=1);

namespace Phil\CarpoolBundle\Domain\Enum;

/**
 * What a car offers, from a closed list the driver ticks. A passenger reads it and is never asked for a need, which
 * may reveal a health condition.
 */
enum RideFeature: string
{
    case WheelchairAccess = 'wheelchair_access';
    case FoldedWheelchair = 'folded_wheelchair';
    case ChildSeat = 'child_seat';
    case ServiceAnimal = 'service_animal';
    case Pets = 'pets';
    case LargeLuggage = 'large_luggage';
    case ScentFree = 'scent_free';
    case SmokeFree = 'smoke_free';

    public function translationKey(): string
    {
        return 'feature.'.$this->value;
    }
}
