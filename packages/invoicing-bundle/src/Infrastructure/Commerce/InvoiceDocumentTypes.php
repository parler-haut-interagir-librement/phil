<?php

declare(strict_types=1);

namespace Phil\InvoicingBundle\Infrastructure\Commerce;

use Override;
use Phil\CommerceBundle\Application\Contract\DocumentTypes;
use Phil\CommerceBundle\Domain\Channel\Visibility;
use Phil\CommerceBundle\Domain\ValueObject\DocumentType;

/**
 * Declares the invoices to the document register of phil/commerce-bundle: a series of their own, without gaps, beside
 * the receipts and credit notes. An invoice is reached by the link of the email that sends it, never listed among the
 * documents of a buyer's account.
 */
final readonly class InvoiceDocumentTypes implements DocumentTypes
{
    public const string CODE = 'invoice';

    public function __construct(
        private string $prefix = 'INV-',
        private int $digits = 8,
    ) {
    }

    #[Override]
    public function documentTypes(): iterable
    {
        return [DocumentType::of(self::CODE, $this->prefix, $this->digits, Visibility::Unlisted)];
    }
}
