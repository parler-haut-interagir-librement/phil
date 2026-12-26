<?php

declare(strict_types=1);

namespace Phil\DonationsBundle\Tests\Functional\App;

use Override;
use Phil\ReceiptEmail\Application\Port\DonationReceiptPdf;
use Phil\ReceiptEmail\Domain\ValueObject\DonationReceipt;

final class ReceiptPdf implements DonationReceiptPdf
{
    #[Override]
    public function render(DonationReceipt $receipt, string $locale): string
    {
        return '%PDF-'.$receipt->serialNumber;
    }
}
