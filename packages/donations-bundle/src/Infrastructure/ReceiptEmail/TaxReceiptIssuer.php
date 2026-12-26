<?php

declare(strict_types=1);

namespace Phil\DonationsBundle\Infrastructure\ReceiptEmail;

use DateTimeImmutable;
use Phil\DonationsBundle\Application\Donor;
use Phil\DonationsBundle\Application\Port\DonorDirectory;
use Phil\DonationsBundle\Domain\Donation\Donation;
use Phil\Money\Money;
use Phil\ReceiptEmail\Application\DonationReceipts;
use Phil\ReceiptEmail\Domain\Donation\GiftKind;
use Phil\ReceiptEmail\Domain\ValueObject\Donation as ReceiptedGift;
use Phil\ReceiptEmail\Domain\ValueObject\Party;
use Psr\Clock\ClockInterface;
use Symfony\Component\Messenger\Exception\UnrecoverableMessageHandlingException;

/**
 * Issues one official tax receipt for one gift or several of the same donor, and marks each with its number. It states
 * the gifts net of what was refunded before, and never the tip, a purchase from the platform.
 *
 * A donor without a name or a postal address cannot have a receipt: the message goes to the failure transport, where it
 * is tried again once the donor's file is complete.
 */
final readonly class TaxReceiptIssuer
{
    /**
     * @param list<string> $funds the funds whose gifts have a receipt; all of them when empty
     */
    public function __construct(
        private DonorDirectory $donors,
        private DonationReceipts $receipts,
        private Charity $charity,
        private ClockInterface $clock,
        private array $funds = [],
    ) {
    }

    /**
     * Whether the gift is still to have a receipt.
     */
    public function isDue(Donation $donation): bool
    {
        return null === $donation->taxReceipt() && $donation->net()->isPositive() && ([] === $this->funds || \in_array($donation->fund, $this->funds, true));
    }

    /**
     * The day the gift was received and so its tax year, which are the charity's, not those of the server.
     */
    public function dayOf(Donation $donation): DateTimeImmutable
    {
        return $donation->receivedAt->setTimezone($this->charity->timeZone);
    }

    /**
     * @param non-empty-list<Donation> $donations the gifts of one donor, in one currency
     * @param DateTimeImmutable|int    $received  the day they were received, or their year
     */
    public function issue(array $donations, DateTimeImmutable|int $received): void
    {
        $donor = $this->donors->donorOf($donations[0]);

        if (!$donor instanceof Donor || null === $donor->name || [] === $donor->address) {
            throw new UnrecoverableMessageHandlingException(\sprintf('The donation %s has no tax receipt: its donor has no name or no postal address.', $donations[0]->id));
        }

        $receipt = $this->receipts->issue(ReceiptedGift::of(
            $this->charity->party(),
            $this->charity->registrationNumber,
            $this->charity->issuedIn,
            Party::of($donor->name, $donor->address),
            $received,
            GiftKind::Cash,
            Money::sum(...array_map(static fn (Donation $donation): Money => $donation->net(), $donations)),
            null,
            null,
            null,
            null,
            $this->charity->signatory,
        ), $this->clock->now()->setTimezone($this->charity->timeZone));

        foreach ($donations as $donation) {
            $donation->recordTaxReceipt($receipt->serialNumber);
        }
    }
}
