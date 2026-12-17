<?php

declare(strict_types=1);

namespace Phil\CheckinBundle\Application\Contract;

use Phil\Checkin\CheckpointId;
use Phil\Checkin\DeviceProfile;

/**
 * The profile of the device asking at a checkpoint, which closes the list of what it may do there. The bundle reads it
 * from its configuration, by checkpoint; an application that signs its kiosks in under accounts of their own names a
 * service that answers from the signed-in user. Never from the device's identifier: the device draws it itself.
 */
interface DeviceProfiles
{
    public function profileAt(CheckpointId $checkpoint): DeviceProfile;
}
