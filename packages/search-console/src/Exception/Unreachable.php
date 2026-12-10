<?php

declare(strict_types=1);

namespace Phil\SearchConsole\Exception;

use Phil\SafeHttp\Exception\SafeHttpException;
use RuntimeException;

/**
 * Google did not answer: the network failed, the time ran out, or the answer was refused by phil/safe-http's limits.
 * Worth trying again later.
 */
final class Unreachable extends RuntimeException implements SearchConsoleException
{
    public static function because(string $endpoint, SafeHttpException $previous): self
    {
        return new self(\sprintf('Google did not answer the request to %s.', $endpoint), 0, $previous);
    }
}
