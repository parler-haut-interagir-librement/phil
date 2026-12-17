<?php

declare(strict_types=1);

namespace Phil\Checkin;

/**
 * What a device may do at a checkpoint. A {@see DeviceProfile} holds a closed list of them: an action no profile lists
 * is refused, whatever the device asks.
 */
enum DeviceAction: string
{
    /** Scan a code to let its holder in. */
    case CheckIn = 'check_in';

    /** Scan a code to see its holder out. */
    case CheckOut = 'check_out';

    /** Download the checkpoint's offline manifest and send back the journal of the scans decided offline. */
    case WorkOffline = 'work_offline';

    /** See who a credential stands for: its label, often the holder's name, in the answers and the manifests. */
    case ShowHolder = 'show_holder';

    /** Find a credential by its holder's name rather than by its code, for a holder who lost theirs. */
    case SearchByName = 'search_by_name';

    /**
     * The action a scan in a direction asks for.
     */
    public static function scan(Direction $direction): self
    {
        return Direction::In === $direction ? self::CheckIn : self::CheckOut;
    }
}
