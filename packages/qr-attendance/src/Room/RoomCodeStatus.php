<?php

declare(strict_types=1);

namespace Phil\QrAttendance\Room;

/**
 * What a scanned room code is.
 */
enum RoomCodeStatus: string
{
    /**
     * Signed by a room key the reader holds, for the current window or one of the grace windows before it.
     */
    case Valid = 'valid';

    /**
     * Signed by a room key the reader holds, for a window that has passed: a photo of the screen kept or sent on.
     */
    case Expired = 'expired';

    /**
     * Not a room code, signed by a key the reader does not hold, altered, or for a window still to come.
     */
    case Invalid = 'invalid';
}
