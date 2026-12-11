<?php

declare(strict_types=1);

namespace Phil\CouponsBundle\Infrastructure\Console;

use Phil\CouponsBundle\Application\Imports;
use Phil\CouponsBundle\Domain\Exception\CouponsException;
use Phil\CouponsBundle\Infrastructure\Csv\CsvRows;
use Symfony\Component\Console\Attribute\Argument;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Attribute\Option;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Formatter\OutputFormatter;
use Symfony\Component\Console\Output\ConsoleOutputInterface;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * `phil:coupons:import`: the codes of a CSV file for an offer, each row checked before any is added.
 */
#[AsCommand(name: 'phil:coupons:import', description: 'Imports promo codes for an offer from a CSV file')]
final readonly class ImportCommand
{
    public function __construct(
        private Imports $imports,
    ) {
    }

    public function __invoke(
        OutputInterface $output,
        #[Argument(description: 'The offer the codes give.')]
        string $offer,
        #[Argument(description: 'The CSV file: a first row of column names, one of them "code".')]
        string $file,
        #[Option(description: 'The separator of the columns: ",", ";" or a tab.')]
        string $delimiter = ',',
        #[Option(description: 'The label of the codes without one, to find the import again.')]
        ?string $label = null,
        #[Option(description: 'Checks the rows without adding any code.')]
        bool $dryRun = false,
    ): int {
        $errors = $output instanceof ConsoleOutputInterface ? $output->getErrorOutput() : $output;

        try {
            $rows = CsvRows::read($file, '\t' === $delimiter ? "\t" : $delimiter);
            $coupons = $dryRun ? $this->imports->prepare($offer, $rows, $label) : $this->imports->import($offer, $rows, $label);
        } catch (CouponsException $couponsException) {
            $errors->writeln(\sprintf('<error>%s</error>', OutputFormatter::escape($couponsException->getMessage())));

            return Command::FAILURE;
        }

        $output->writeln(\sprintf($dryRun ? '%d codes for the offer %s can be imported; none was added.' : '%d codes imported for the offer %s.', \count($coupons), OutputFormatter::escape($offer)));

        return Command::SUCCESS;
    }
}
