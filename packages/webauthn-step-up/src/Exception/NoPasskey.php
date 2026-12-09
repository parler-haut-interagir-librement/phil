<?php

declare(strict_types=1);

namespace Phil\WebauthnStepUp\Exception;

use RuntimeException;

/**
 * The signed-in person has no passkey to confirm with: the application offers its own fallback, such as the
 * password, or asks them to add a passkey first. The person is already known, so saying so reveals nothing.
 */
final class NoPasskey extends RuntimeException implements StepUpException
{
    public static function none(): self
    {
        return new self('The person has no passkey to confirm the action with.');
    }
}
