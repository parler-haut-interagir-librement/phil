<?php

declare(strict_types=1);

namespace Phil\DonationsBundle\Infrastructure\ReceiptEmail;

use Phil\DonationsBundle\Application\Donor;
use Phil\DonationsBundle\Application\Port\DonorDirectory;
use Phil\DonationsBundle\Domain\Contract\DonationRepository;
use Phil\DonationsBundle\Domain\Donation\Donation;
use Phil\ReceiptEmail\Application\Recipient;
use Phil\ReceiptEmail\Domain\ValueObject\DonationReceipt;
use Symfony\Component\Mime\Address;

/**
 * Who receives the tax receipt of a gift: what the application's `RecipientDirectory` of phil/receipt-email answers from
 * `donationRecipient()`. Null when the receipt is not one of a gift stored here, or its donor has no e-mail address.
 */
final readonly class TaxReceiptRecipients
{
    public function __construct(
        private DonationRepository $donations,
        private DonorDirectory $donors,
        private string $defaultLocale = 'en',
    ) {
    }

    public function recipientOf(DonationReceipt $receipt): ?Recipient
    {
        $donation = $this->donations->ofTaxReceipt($receipt->serialNumber);
        $donor = $donation instanceof Donation ? $this->donors->donorOf($donation) : null;

        return $donor instanceof Donor && null !== $donor->email
            ? new Recipient(new Address($donor->email, $donor->name ?? ''), $donor->locale ?? $this->defaultLocale)
            : null;
    }
}
