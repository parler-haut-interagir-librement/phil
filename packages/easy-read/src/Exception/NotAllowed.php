<?php

declare(strict_types=1);

namespace Phil\EasyRead\Exception;

use RuntimeException;

/**
 * The member may not take that step: the author of a version reviewing it.
 */
final class NotAllowed extends RuntimeException implements EasyReadExceptionInterface
{
    public static function ownVersion(): self
    {
        return new self('The author of a version does not review it: another person does.');
    }
}
