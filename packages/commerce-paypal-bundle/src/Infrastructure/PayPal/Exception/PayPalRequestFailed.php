<?php

declare(strict_types=1);

namespace Phil\CommercePaypalBundle\Infrastructure\PayPal\Exception;

use RuntimeException;

/**
 * PayPal refused a request, or answered with something else than the request asks for. The exception names PayPal's
 * status, error name, first issue and debug id, never the request's body nor PayPal's message, which may repeat it.
 */
final class PayPalRequestFailed extends RuntimeException implements PayPalException
{
    public function __construct(
        string $message,
        public readonly int $status,
        public readonly ?string $name,
        public readonly ?string $issue,
        public readonly ?string $debugId,
    ) {
        parent::__construct($message);
    }

    public static function refused(string $method, string $path, int $status, ?string $name, ?string $issue, ?string $debugId): self
    {
        return new self(
            \sprintf('PayPal answered %d to %s %s (%s, %s).', $status, $method, $path, $name ?? 'no name', $issue ?? 'no issue'),
            $status,
            $name,
            $issue,
            $debugId,
        );
    }

    public static function unexpected(string $method, string $path, string $what, int $status = 200, ?string $debugId = null): self
    {
        return new self(\sprintf('PayPal answered %s %s with %s.', $method, $path, $what), $status, null, null, $debugId);
    }
}
