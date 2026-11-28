<?php

declare(strict_types=1);

namespace Phil\SecretSanta\Exception;

use Throwable;

/**
 * Every exception the library throws, for an application that catches them together.
 */
interface SecretSantaException extends Throwable
{
}
