<?php

declare(strict_types=1);

namespace Phil\CheckinBundle\Infrastructure\Profiles;

use Override;
use Phil\Checkin\CheckpointId;
use Phil\Checkin\DeviceProfile;
use Phil\CheckinBundle\Application\Contract\DeviceProfiles;

/**
 * The profiles of the configuration, `phil_checkin.profiles`: the one of each checkpoint named, the default elsewhere.
 */
final readonly class ConfiguredDeviceProfiles implements DeviceProfiles
{
    /**
     * @param array<string, DeviceProfile> $checkpoints the profile of each checkpoint, by its name
     */
    public function __construct(
        private DeviceProfile $default = DeviceProfile::Scanner,
        private array $checkpoints = [],
    ) {
    }

    #[Override]
    public function profileAt(CheckpointId $checkpoint): DeviceProfile
    {
        return $this->checkpoints[$checkpoint->value] ?? $this->default;
    }
}
