<?php

declare(strict_types=1);

namespace Phil\EasyReadBundle\Application\Exception;

use Throwable;

/**
 * Every exception the bundle throws of its own; those of phil/easy-read keep their own interface.
 */
interface EasyReadBundleExceptionInterface extends Throwable
{
}
