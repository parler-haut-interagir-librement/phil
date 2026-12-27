<?php

declare(strict_types=1);

namespace Phil\EditorialCalendarBundle\Domain\Exception;

use Throwable;

/**
 * Every exception of the bundle: one `catch` covers them all.
 */
interface EditorialCalendarBundleException extends Throwable
{
}
