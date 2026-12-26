<?php

declare(strict_types=1);

namespace Phil\DonationsBundle\Infrastructure\ReceiptEmail;

use Phil\DonationsBundle\Application\Message\IssueTaxReceipt;
use Phil\DonationsBundle\Domain\Contract\DonationRepository;
use Phil\DonationsBundle\Domain\Donation\Donation;
use Phil\DonationsBundle\Domain\Exception\DonationRefused;
use Phil\ReceiptEmail\Infrastructure\Messenger\SendDonationReceipt;
use Symfony\Component\Messenger\MessageBusInterface;

/**
 * Issues the official tax receipt of a gift through phil/receipt-email, once, then asks for its e-mail.
 *
 * The number is taken, the receipt kept and the gift marked in one transaction: the application's numbering and storage
 * of the receipts write through the same connection. The e-mail is asked for once that transaction is over, since what
 * sends it reads the receipt and the gift again; a message tried again asks for the e-mail of the receipt already
 * issued.
 */
final readonly class IssueTaxReceiptHandler
{
    public function __construct(
        private DonationRepository $donations,
        private TaxReceiptIssuer $issuer,
        private MessageBusInterface $bus,
        private bool $attachPdf = false,
    ) {
    }

    public function __invoke(IssueTaxReceipt $message): void
    {
        $changed = $this->donations->change($message->donation, function (Donation $donation): void {
            if ($this->issuer->isDue($donation)) {
                $this->issuer->issue([$donation], $this->issuer->dayOf($donation));
            }
        });

        if (!$changed instanceof Donation) {
            // The payment may not be committed yet: Messenger tries again.
            throw DonationRefused::because(\sprintf('The donation %s is not stored yet.', $message->donation));
        }

        $serialNumber = $changed->taxReceipt();

        if (null !== $serialNumber && $changed->net()->isPositive()) {
            $this->bus->dispatch(new SendDonationReceipt($serialNumber, $this->attachPdf));
        }
    }
}
