<?php

declare(strict_types=1);

namespace Phil\Checkin;

/**
 * What kind of device checks in, and the closed list of what it may do (CVE-2026-131166 of pretix: a kiosk allowed to
 * search attendees by name). The application gives each device its profile from who is signed in on it, never from
 * what the device says of itself.
 */
enum DeviceProfile: string
{
    /**
     * A self-service kiosk nobody staffs: it lets holders in by their code, online only, and shows no name — whoever
     * stands in front of it can try codes or names, and whoever carries it away holds no manifest.
     */
    case Kiosk = 'kiosk';

    /** A scanner held by the door staff: in and out, offline, with the holder's label. */
    case Scanner = 'scanner';

    /** The welcome desk, staffed: everything a scanner does, and finding a holder by name. */
    case Desk = 'desk';

    /**
     * @return list<DeviceAction>
     */
    public function actions(): array
    {
        return match ($this) {
            self::Kiosk => [DeviceAction::CheckIn],
            self::Scanner => [DeviceAction::CheckIn, DeviceAction::CheckOut, DeviceAction::WorkOffline, DeviceAction::ShowHolder],
            self::Desk => [DeviceAction::CheckIn, DeviceAction::CheckOut, DeviceAction::WorkOffline, DeviceAction::ShowHolder, DeviceAction::SearchByName],
        };
    }

    public function allows(DeviceAction $action): bool
    {
        return \in_array($action, $this->actions(), true);
    }
}
