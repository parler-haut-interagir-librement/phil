<?php

declare(strict_types=1);

namespace Phil\InvoicingBundle\Domain\Exception;

use DomainException;

/**
 * A value the bundle refuses, or a change the state of an invoice does not allow: a line added once it is issued, a
 * payment above its balance, a second payment under the same reference.
 */
final class InvalidInvoice extends DomainException implements InvoicingExceptionInterface
{
    public static function because(string $reason): self
    {
        return new self($reason);
    }
}
