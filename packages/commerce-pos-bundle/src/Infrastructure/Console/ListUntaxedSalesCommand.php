<?php

declare(strict_types=1);

namespace Phil\CommercePosBundle\Infrastructure\Console;

use Override;
use Phil\CommercePosBundle\Application\Contract\UntaxedSales;
use Phil\CommercePosBundle\Application\UntaxedSale;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 *     bin/console phil:commerce-pos:untaxed-sales --limit=50 --after=<id>.
 *
 * Lists the offline sales imported without tax, one page at a time, and changes nothing. It names no cashier and no
 * customer.
 */
#[AsCommand(name: 'phil:commerce-pos:untaxed-sales', description: 'Lists the offline sales imported without tax, changing nothing')]
final class ListUntaxedSalesCommand extends Command
{
    private const int DEFAULT_LIMIT = 50;

    private const int MAX_LIMIT = 500;

    public function __construct(
        private readonly UntaxedSales $sales,
    ) {
        parent::__construct();
    }

    #[Override]
    protected function configure(): void
    {
        $this
            ->addOption('limit', null, InputOption::VALUE_REQUIRED, \sprintf('How many sales a page lists, 1 to %d', self::MAX_LIMIT), (string) self::DEFAULT_LIMIT)
            ->addOption('after', null, InputOption::VALUE_REQUIRED, 'The id of the last sale of the page before');
    }

    #[Override]
    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $limit = filter_var($input->getOption('limit'), \FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => self::MAX_LIMIT]]);

        if (false === $limit) {
            $io->error(\sprintf('--limit is a whole number from 1 to %d.', self::MAX_LIMIT));

            return Command::INVALID;
        }

        $after = $input->getOption('after');
        // One more than the page tells whether another follows.
        $sales = $this->sales->importedWithoutTax(\is_string($after) ? $after : null, $limit + 1);
        $page = \array_slice($sales, 0, $limit);

        if ([] === $page) {
            $io->success('No offline sale without a tax zone is left to list.');

            return Command::SUCCESS;
        }

        $io->table(['Sale', 'Register', 'Rung up', 'Imported', 'Prices', 'Discrepancy'], array_map(static fn (UntaxedSale $sale): array => [
            $sale->id,
            $sale->register,
            $sale->rungAt->format(\DATE_ATOM),
            $sale->importedAt->format(\DATE_ATOM),
            $sale->taxIncluded ? 'taxes included' : 'taxes added',
            \sprintf('%d %s', $sale->discrepancy->minorUnits, $sale->discrepancy->currency->code),
        ], $page));
        $io->text("Discrepancy: the server's total less the register's, in minor units. Nothing was changed.");
        $io->warning([
            'These sales have no tax zone. The command cannot tell why, nor what each one owes:',
            '- prices with taxes included: the total is right and the discrepancy shows nothing, but no tax was taken out of it;',
            '- a sale that really was exempt, or a shop that charges no tax, is listed too, and owes nothing;',
            '- a sale with a tax zone is never listed, even when that zone gave no tax.',
        ]);

        if (\count($sales) > $limit) {
            $io->text(\sprintf('More sales follow: --after=%s', end($page)->id));
        }

        return Command::SUCCESS;
    }
}
