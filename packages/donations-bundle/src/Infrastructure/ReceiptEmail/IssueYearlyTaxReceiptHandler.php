<?php

declare(strict_types=1);

namespace Phil\DonationsBundle\Infrastructure\ReceiptEmail;

use Phil\DonationsBundle\Application\Message\IssueYearlyTaxReceipt;
use Phil\DonationsBundle\Domain\Contract\DonationRepository;
use Phil\DonationsBundle\Domain\Donation\Donation;
use Phil\DonationsBundle\Domain\Exception\DonationRefused;
use Phil\ReceiptEmail\Infrastructure\Messenger\SendDonationReceipt;
use Symfony\Component\Messenger\MessageBusInterface;

/**
 * Issues one official tax receipt for the gifts a donor made in the year of the one named, in its currency, then asks for
 * its e-mail. The gifts that have a receipt already are left out, so that none is ever stated twice. The gift of a guest,
 * whom nothing ties to other gifts, has a receipt of its own.
 *
 * The transaction, and a message tried again, are those of `IssueTaxReceiptHandler`.
 */
final readonly class IssueYearlyTaxReceiptHandler
{
    public function __construct(
        private DonationRepository $donations,
        private TaxReceiptIssuer $issuer,
        private MessageBusInterface $bus,
        private bool $attachPdf = false,
    ) {
    }

    public function __invoke(IssueYearlyTaxReceipt $message): void
    {
        $named = $this->donations->find($message->donation);

        if (!$named instanceof Donation) {
            throw DonationRefused::because(\sprintf('The donation %s is not stored.', $message->donation));
        }

        $serialNumber = null;
        $this->donations->changeAll($this->sameYear($named), function (array $donations) use ($named, &$serialNumber): void {
            // Read again under the lock: another worker may have issued the receipt meanwhile.
            foreach ($donations as $donation) {
                if ($donation->id === $named->id) {
                    $serialNumber = $donation->taxReceipt();
                }
            }

            $due = array_values(array_filter($donations, $this->issuer->isDue(...)));

            if (null === $serialNumber && [] !== $due) {
                $this->issuer->issue($due, $this->yearOf($named));
                $serialNumber = $due[0]->taxReceipt();
            }
        });

        if (null !== $serialNumber) {
            $this->bus->dispatch(new SendDonationReceipt($serialNumber, $this->attachPdf));
        }
    }

    /**
     * @return list<string>
     */
    private function sameYear(Donation $named): array
    {
        if (null === $named->customer) {
            return [$named->id];
        }

        $ids = [];

        foreach ($this->donations->ofCustomer($named->customer) as $donation) {
            if ($this->yearOf($donation) === $this->yearOf($named) && $donation->amount->currency->equals($named->amount->currency)) {
                $ids[] = $donation->id;
            }
        }

        return $ids;
    }

    private function yearOf(Donation $donation): int
    {
        return (int) $this->issuer->dayOf($donation)->format('Y');
    }
}
