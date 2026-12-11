<?php

declare(strict_types=1);

namespace Phil\InvoicingBundle\Infrastructure\Commerce;

use Override;
use Phil\CommerceBundle\Application\DocumentRegister;
use Phil\InvoicingBundle\Application\Port\InvoiceNumbers;

/**
 * The invoice numbers from the register of phil/commerce-bundle, under the lock its series takes until the transaction
 * ends.
 */
final readonly class RegisterInvoiceNumbers implements InvoiceNumbers
{
    public function __construct(
        private DocumentRegister $register,
    ) {
    }

    #[Override]
    public function next(): string
    {
        return $this->register->next(InvoiceDocumentTypes::CODE);
    }
}
