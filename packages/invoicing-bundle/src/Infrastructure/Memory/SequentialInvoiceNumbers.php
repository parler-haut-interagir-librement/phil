<?php

declare(strict_types=1);

namespace Phil\InvoicingBundle\Infrastructure\Memory;

use Override;
use Phil\InvoicingBundle\Application\Port\InvoiceNumbers;

/**
 * Numbers counted in memory from 1, for tests and demonstrations: the count is lost with the process.
 */
final class SequentialInvoiceNumbers implements InvoiceNumbers
{
    private int $last = 0;

    public function __construct(
        private readonly string $prefix = 'INV-',
        private readonly int $digits = 8,
    ) {
    }

    #[Override]
    public function next(): string
    {
        return $this->prefix.str_pad((string) ++$this->last, $this->digits, '0', \STR_PAD_LEFT);
    }

    public function reset(): void
    {
        $this->last = 0;
    }
}
