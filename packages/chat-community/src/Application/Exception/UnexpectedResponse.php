<?php

declare(strict_types=1);

namespace Phil\ChatCommunity\Application\Exception;

use RuntimeException;

/**
 * The chat service answered with a body this package cannot read.
 */
final class UnexpectedResponse extends RuntimeException
{
}
