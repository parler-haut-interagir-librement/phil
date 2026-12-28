<?php

declare(strict_types=1);

namespace Phil\CommerceBundle\Domain\Exception;

use RuntimeException;
use Throwable;

/**
 * A refund granted and stored, whose execution failed: the processor may have been asked or not. It is taken up again
 * under the same idempotency key by `SingleStepRefunds::finish()`; another one is never granted in its place.
 */
final class RefundNotExecuted extends RuntimeException
{
    public function __construct(public readonly string $refundId, Throwable $previous)
    {
        parent::__construct(\sprintf('The refund %s is granted, but its execution failed: take it up again, never grant another.', $refundId), previous: $previous);
    }
}
