<?php

declare(strict_types=1);

namespace Phil\CommerceBundle\Domain\Exception;

use RuntimeException;
use Throwable;

/**
 * A charge without the buyer is stored, but its outcome is not: the processor may have taken the money or not. It is
 * taken up again under the same idempotency key by `OffSessionCharges::finish()`, or by `charge()` with the same key.
 */
final class ChargeNotConfirmed extends RuntimeException
{
    public function __construct(public readonly string $paymentId, Throwable $previous)
    {
        parent::__construct(\sprintf('The outcome of the charge of the payment %s is unknown: take it up again, never charge under another key.', $paymentId), previous: $previous);
    }
}
