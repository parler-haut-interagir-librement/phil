<?php

declare(strict_types=1);

namespace Phil\LodgingBundle\Domain;

/**
 * Why a bed is refused to a guest.
 */
enum BedRefusal: string
{
    /** Another guest sleeps in it on one of the nights, and it sleeps no more. */
    case Occupied = 'occupied';

    /** The guest cannot sleep in an upper bunk. */
    case UpperBunk = 'upper_bunk';

    /** The room lacks a feature the guest needs. */
    case NeedNotMet = 'need_not_met';

    /** A double bed shared with a guest the two did not both ask for. */
    case SharedWithStranger = 'shared_with_stranger';
}
