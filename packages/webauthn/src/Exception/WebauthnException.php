<?php

declare(strict_types=1);

namespace Phil\Webauthn\Exception;

use Throwable;

/**
 * What every exception of the library implements, so that a caller catches them all at once.
 */
interface WebauthnException extends Throwable
{
}
