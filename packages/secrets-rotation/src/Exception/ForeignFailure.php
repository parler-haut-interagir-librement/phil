<?php

declare(strict_types=1);

namespace Phil\SecretsRotation\Exception;

use RuntimeException;
use Throwable;

/**
 * An exception of the application's own code — a tester, a store, a rewrap progress, an event listener — or of what
 * that code calls. Only its class and place are kept, not its message nor itself: they could hold a provider's data.
 */
final class ForeignFailure extends RuntimeException implements SecretsRotationExceptionInterface
{
    /**
     * The exception itself when it is one of the package, whose messages hold no material.
     */
    public static function of(string $secret, Throwable $throwable): SecretsRotationExceptionInterface
    {
        return $throwable instanceof SecretsRotationExceptionInterface
            ? $throwable
            : new self(\sprintf('Secret "%s": %s thrown at %s:%d.', $secret, get_debug_type($throwable), basename($throwable->getFile()), $throwable->getLine()));
    }
}
