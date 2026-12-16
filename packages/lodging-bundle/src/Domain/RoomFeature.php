<?php

declare(strict_types=1);

namespace Phil\LodgingBundle\Domain;

/**
 * What a room offers that a guest may need.
 */
enum RoomFeature: string
{
    case GroundFloor = 'ground_floor';
    case StepFree = 'step_free';
    case PrivateBathroom = 'private_bathroom';
    case Quiet = 'quiet';
}
