<?php

declare(strict_types=1);

namespace Phil\DonationsBundle\Infrastructure\ReceiptEmail;

use DateInterval;
use DateTimeImmutable;
use Phil\DonationsBundle\Application\Message\IssueYearlyTaxReceipt;
use Phil\DonationsBundle\Domain\Contract\DonationRepository;
use Phil\DonationsBundle\Domain\Exception\DonationRefused;
use Psr\Clock\ClockInterface;
use Symfony\Component\Messenger\MessageBusInterface;

/**
 * Asks for the tax receipts of a year that is over, one per donor and currency. Asked again, it covers only the gifts
 * that still have none.
 */
final readonly class YearlyTaxReceipts
{
    public function __construct(
        private DonationRepository $donations,
        private TaxReceiptIssuer $issuer,
        private Charity $charity,
        private MessageBusInterface $bus,
        private ClockInterface $clock,
    ) {
    }

    /**
     * The last year that is over where the charity is.
     */
    public function lastYear(): int
    {
        return (int) $this->clock->now()->setTimezone($this->charity->timeZone)->sub(new DateInterval('P1Y'))->format('Y');
    }

    /**
     * @return int how many receipts were asked for
     *
     * @throws DonationRefused when the year is not over, or is before 1900
     */
    public function ask(int $year): int
    {
        if ($year < 1900 || $year > $this->lastYear()) {
            throw DonationRefused::because(\sprintf('The tax receipts of a year are issued once it is over, from 1900 to %d; %d is not.', $this->lastYear(), $year));
        }

        $guests = [];
        $donors = [];

        foreach ($this->donations->withoutTaxReceipt($this->startOf($year), $this->startOf($year + 1)) as $donation) {
            if (!$this->issuer->isDue($donation)) {
                continue;
            }

            if (null === $donation->customer) {
                $guests[] = new IssueYearlyTaxReceipt($donation->id);
            } else {
                $donors[$donation->amount->currency->code][$donation->customer] ??= new IssueYearlyTaxReceipt($donation->id);
            }
        }

        $asked = 0;

        foreach ([$guests, ...$donors] as $messages) {
            foreach ($messages as $message) {
                $this->bus->dispatch($message);
                ++$asked;
            }
        }

        return $asked;
    }

    private function startOf(int $year): DateTimeImmutable
    {
        return new DateTimeImmutable(\sprintf('%d-01-01 00:00:00', $year), $this->charity->timeZone);
    }
}
