<?php

declare(strict_types=1);

namespace Phil\InvoicingBundle\Domain\Exception;

use RuntimeException;
use Throwable;

/**
 * What a sender throws when it could not send an invoice or a reminder: a reminder run counts the invoice as failed,
 * records no reminder, and tries again on its next run.
 */
final class InvoiceNotSent extends RuntimeException implements InvoicingExceptionInterface
{
    public static function because(string $reason, ?Throwable $previous = null): self
    {
        return new self($reason, previous: $previous);
    }

    public static function noSender(): self
    {
        return new self('No sender is configured: name an InvoiceSender service under phil_invoicing.sender.');
    }
}
