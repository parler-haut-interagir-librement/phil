<?php

declare(strict_types=1);

namespace Phil\ErrorTrackingBundle\Infrastructure\Http;

use ReflectionClass;
use Symfony\Component\HttpKernel\Attribute\WithHttpStatus;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Throwable;

/**
 * Tells the exceptions that answer with a status below 500, the visitor's mistake rather than the application's: the
 * HTTP exceptions, and those `#[WithHttpStatus]` gives a status, on their class, a parent or an interface, as the
 * kernel reads it — a denied access and a missing login among them, which the firewall turns into an answer later.
 */
final class ClientErrors
{
    private function __construct()
    {
    }

    public static function contains(Throwable $throwable): bool
    {
        $status = self::status($throwable);

        return null !== $status && $status < 500;
    }

    private static function status(Throwable $throwable): ?int
    {
        if ($throwable instanceof HttpExceptionInterface) {
            return $throwable->getStatusCode();
        }

        foreach ([$throwable::class, ...class_parents($throwable), ...class_implements($throwable)] as $class) {
            foreach (new ReflectionClass($class)->getAttributes(WithHttpStatus::class) as $attribute) {
                return $attribute->newInstance()->statusCode;
            }
        }

        return null;
    }
}
