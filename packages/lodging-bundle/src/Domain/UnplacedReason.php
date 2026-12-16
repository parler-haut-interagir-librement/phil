<?php

declare(strict_types=1);

namespace Phil\LodgingBundle\Domain;

/**
 * Why a plan left a guest without a bed.
 */
enum UnplacedReason: string
{
    /** No room with a free bed meets every need of the guest, or of the group they room with. */
    case NoRoomMeetsNeeds = 'no_room_meets_needs';

    /** Rooms meet the needs, but others took their beds. */
    case NoRoomLeft = 'no_room_left';

    /** The room the guest was placed in has no lower bed left for them. */
    case NoLowerBed = 'no_lower_bed';
}
