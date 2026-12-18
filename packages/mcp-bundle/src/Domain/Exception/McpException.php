<?php

declare(strict_types=1);

namespace Phil\McpBundle\Domain\Exception;

use Throwable;

/**
 * What every exception of the bundle implements, to catch them all at once.
 */
interface McpException extends Throwable
{
}
