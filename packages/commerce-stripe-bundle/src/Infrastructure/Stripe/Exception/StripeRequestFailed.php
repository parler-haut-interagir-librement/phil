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
        /** The PaymentIntent Stripe created and then declined — a card refused, an authentication the buyer must give. */
        public readonly ?string $paymentIntent = null,
    ) {
        parent::__construct($message);
    }

    /**
     * Whether Stripe refused the request for what it asks, before creating anything. A key refused, a limit reached, an
     * idempotency key in use or an error of Stripe's own does not tell.
     */
    public function createdNothing(): bool
    {
        return null === $this->paymentIntent
            && \in_array($this->status, [400, 402, 404], true)
            && \in_array($this->type, ['card_error', 'invalid_request_error'], true);
    }

    public static function refused(string $method, string $path, int $status, ?string $type, ?string $errorCode, ?string $requestId, ?string $paymentIntent = null): self
    {
        return new self(
            \sprintf('Stripe answered %d to %s %s (%s, %s).', $status, $method, $path, $type ?? 'no type', $errorCode ?? 'no code'),
            $status,
            $type,
            $errorCode,
            $requestId,
            $paymentIntent,
        );
    }

    public static function unexpected(string $method, string $path, string $what, int $status = 200, ?string $requestId = null): self
    {
        return new self(\sprintf('Stripe answered %s %s with %s.', $method, $path, $what), $status, null, null, $requestId);
    }
}
