<?php

declare(strict_types=1);

namespace Phil\InvoicingBundle\Infrastructure\Commerce;

use Override;
use Phil\CommerceBundle\Application\DocumentRegister;
use Phil\InvoicingBundle\Application\Port\InvoiceNumbers;
use Phil\InvoicingBundle\Domain\Model\Invoice;
use Phil\InvoicingBundle\Domain\Repository\InvoiceRepository;

/**
 * The invoice numbers from the register of phil/commerce-bundle, under the lock its series takes until the transaction
 * ends.
 *
 * Before phil/commerce-bundle 0.8.0-alpha the counter was not stored: the first invoice was, and its number would be
 * given again. A number the invoices hold already is passed over, so that such a series goes on after them.
 */
final readonly class RegisterInvoiceNumbers implements InvoiceNumbers
{
    public function __construct(
        private DocumentRegister $register,
        private ?InvoiceRepository $invoices = null,
    ) {
    }

    #[Override]
    public function next(): string
    {
        $number = $this->register->next(InvoiceDocumentTypes::CODE);

        while ($this->invoices?->findByNumber($number) instanceof Invoice) {
            $following = $this->register->next(InvoiceDocumentTypes::CODE);

            // An earlier phil/commerce-bundle gives the same number until the entity manager is flushed.
            if ($following === $number) {
                break;
            }

            $number = $following;
        }

        return $number;
    }
}
