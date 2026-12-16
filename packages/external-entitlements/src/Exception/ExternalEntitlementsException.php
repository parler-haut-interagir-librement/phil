<?php

declare(strict_types=1);

namespace Phil\ExternalEntitlements\Exception;

use Throwable;

/**
 * Every exception the library throws, so that an application maps them in one place.
 */
interface ExternalEntitlementsException extends Throwable
{
}
