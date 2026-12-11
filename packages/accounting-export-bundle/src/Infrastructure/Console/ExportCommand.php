<?php

declare(strict_types=1);

namespace Phil\AccountingExportBundle\Infrastructure\Console;

use DateTimeImmutable;
use DateTimeZone;
use Phil\AccountingExportBundle\Application\AccountingExporter;
use Phil\AccountingExportBundle\Domain\Exception\InvalidEntry;
use Symfony\Component\Console\Attribute\Argument;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Attribute\Option;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Output\ConsoleOutputInterface;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * `phil:accounting:export 2026-12-01 2026-12-31 --format=beancount`: the entries of the payouts of a period, written to
 * the standard output for the accounting program to import; errors go to the error output, so that a redirection
 * keeps the entries alone.
 */
#[AsCommand(name: 'phil:accounting:export', description: 'Writes the entries of the payouts of a period')]
final readonly class ExportCommand
{
    public function __construct(
        private AccountingExporter $exporter,
    ) {
    }

    public function __invoke(
        OutputInterface $output,
        #[Argument(description: 'The first day, as YYYY-MM-DD.')]
        string $from,
        #[Argument(description: 'The last day, as YYYY-MM-DD.')]
        string $to,
        #[Option(description: 'csv, beancount, ledger, or a format of the application.')]
        string $format = 'csv',
    ): int {
        $errors = $output instanceof ConsoleOutputInterface ? $output->getErrorOutput() : $output;
        $first = $this->day($from);
        $last = $this->day($to);

        if (!$first instanceof DateTimeImmutable || !$last instanceof DateTimeImmutable) {
            $errors->writeln('A day is written YYYY-MM-DD.');

            return Command::INVALID;
        }

        try {
            $output->write($this->exporter->export($first, $last, $format), false, OutputInterface::OUTPUT_RAW);
        } catch (InvalidEntry $invalidEntry) {
            $errors->writeln($invalidEntry->getMessage());

            return Command::FAILURE;
        }

        return Command::SUCCESS;
    }

    private function day(string $day): ?DateTimeImmutable
    {
        $date = DateTimeImmutable::createFromFormat('!Y-m-d', $day, new DateTimeZone('UTC'));

        return false !== $date && $date->format('Y-m-d') === $day ? $date : null;
    }
}
