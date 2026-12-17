<?php

declare(strict_types=1);

namespace Phil\SecretsRotationBundle\Application;

/**
 * Takes every step that is due for every secret of the inventory; sent once a day by the schedule
 * `phil_secrets_rotation`. It carries nothing: the handler reads the inventory and the clock.
 */
final readonly class AdvanceSecrets
{
}
