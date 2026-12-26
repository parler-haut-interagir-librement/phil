<?php

declare(strict_types=1);

namespace Phil\DonationsBundle\Infrastructure\Console;

use Phil\DonationsBundle\Domain\Exception\DonationRefused;
use Phil\DonationsBundle\Infrastructure\ReceiptEmail\YearlyTaxReceipts;
use Symfony\Component\Console\Attribute\Argument;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand('phil:donations:tax-receipts', 'Ask for the tax receipts of a year, one per donor')]
final readonly class TaxReceiptsCommand
{
    public function __construct(
        private YearlyTaxReceipts $receipts,
    ) {
    }

    public function __invoke(SymfonyStyle $io, #[Argument('The year of the gifts; the last one that is over by default')] ?int $year = null): int
    {
        $year ??= $this->receipts->lastYear();

        try {
            $io->success(\sprintf('%d tax receipts asked for, for the gifts of %d.', $this->receipts->ask($year), $year));
        } catch (DonationRefused $donationRefused) {
            $io->error($donationRefused->getMessage());

            return Command::INVALID;
        }

        return Command::SUCCESS;
    }
}
