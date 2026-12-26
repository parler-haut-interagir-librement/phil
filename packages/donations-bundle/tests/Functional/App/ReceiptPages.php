<?php

declare(strict_types=1);

namespace Phil\DonationsBundle\Tests\Functional\App;

use Override;
use Phil\DonationsBundle\Infrastructure\ReceiptEmail\TaxReceiptRecipients;
use Phil\ReceiptEmail\Application\Port\PaymentReceiptSource;
use Phil\ReceiptEmail\Application\Port\ReceiptRenderer;
use Phil\ReceiptEmail\Application\Port\RecipientDirectory;
use Phil\ReceiptEmail\Application\ReceiptMessage;
use Phil\ReceiptEmail\Application\Recipient;
use Phil\ReceiptEmail\Application\RenderedReceipt;
use Phil\ReceiptEmail\Domain\ValueObject\DonationReceipt;
use Phil\ReceiptEmail\Domain\ValueObject\PaymentReceipt;

/**
 * The other ports of phil/receipt-email, the recipient of a tax receipt as the documentation says to give it.
 */
final readonly class ReceiptPages implements PaymentReceiptSource, ReceiptRenderer, RecipientDirectory
{
    public function __construct(
        private ?TaxReceiptRecipients $recipients = null,
    ) {
    }

    #[Override]
    public function donationRecipient(DonationReceipt $receipt): ?Recipient
    {
        return $this->recipients?->recipientOf($receipt);
    }

    #[Override]
    public function paymentRecipient(PaymentReceipt $receipt): ?Recipient
    {
        return null;
    }

    #[Override]
    public function find(string $number): ?PaymentReceipt
    {
        return null;
    }

    #[Override]
    public function render(ReceiptMessage $message): RenderedReceipt
    {
        return new RenderedReceipt('Tax receipt', 'Thank you', '<p>Receipt</p>', 'Receipt');
    }
}
