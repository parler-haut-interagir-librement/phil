<?php

declare(strict_types=1);

namespace Phil\IdentityProviderGoogleBundle\Application\Exception;

use RuntimeException;

/**
 * A store that did not keep what a security event asked of it: a hold, its release, or the mark of a token acted on.
 * The token is not acknowledged, so that the transmitter sends it again.
 */
final class StateNotKept extends RuntimeException
{
    public static function hold(): self
    {
        return new self('The hold of the subject could not be written.');
    }

    public static function release(): self
    {
        return new self('The release of the subject could not be written.');
    }

    public static function token(): self
    {
        return new self('The security event token could not be marked as received.');
    }
}
