<?php

declare(strict_types=1);

namespace Phil\InvoicingBundle\Domain\Exception;

use RuntimeException;
use Throwable;

/**
 * The store gave a change up for others each time it was run. Nothing was changed: it may be tried again.
 */
final class InvoiceBusy extends RuntimeException implements InvoicingExceptionInterface
{
    public static function after(int $attempts, Throwable $previous): self
    {
        return new self(\sprintf('The database gave the change up %d times for others made at the same moment. Nothing was changed: try again.', $attempts), previous: $previous);
    }
}
