<?php

declare(strict_types=1);

namespace Phil\CommerceStripeBundle\Infrastructure\Stripe\Exception;

use RuntimeException;

/**
 * Stripe refused a request, or answered with something that is not what the request asks for. The exception names
 * Stripe's status, error type and code and its request id, never the request's parameters nor Stripe's message, which
 * may repeat them.
 */
final class StripeRequestFailed extends RuntimeException implements StripeException
{
    public function __construct(
        string $message,
        public readonly int $status,
        public readonly ?string $type,
        public readonly ?string $errorCode,
        public readonly ?string $requestId,
    ) {
        parent::__construct($message);
    }

    public static function refused(string $method, string $path, int $status, ?string $type, ?string $errorCode, ?string $requestId): self
    {
        return new self(
            \sprintf('Stripe answered %d to %s %s (%s, %s).', $status, $method, $path, $type ?? 'no type', $errorCode ?? 'no code'),
            $status,
            $type,
            $errorCode,
            $requestId,
        );
    }

    public static function unexpected(string $method, string $path, string $what, int $status = 200, ?string $requestId = null): self
    {
        return new self(\sprintf('Stripe answered %s %s with %s.', $method, $path, $what), $status, null, null, $requestId);
    }
}
