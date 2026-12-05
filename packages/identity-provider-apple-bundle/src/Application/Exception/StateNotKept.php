<?php

declare(strict_types=1);

namespace Phil\IdentityProviderAppleBundle\Application\Exception;

use RuntimeException;

/**
 * A store that did not keep what a notification asked of it: the mark of a notification acted on. Apple is not
 * acknowledged, so that it sends the notification again.
 */
final class StateNotKept extends RuntimeException
{
    public static function notification(): self
    {
        return new self('The notification could not be marked as received.');
    }
}
