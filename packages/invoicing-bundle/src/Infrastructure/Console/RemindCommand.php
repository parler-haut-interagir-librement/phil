<?php

declare(strict_types=1);

namespace Phil\InvoicingBundle\Infrastructure\Console;

use Phil\InvoicingBundle\Application\InvoiceDesk;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Attribute\Option;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * `phil:invoicing:remind`, once a day from the scheduler: each overdue invoice gets the reminder it is due. It writes
 * invoice numbers and counts, never a customer.
 */
#[AsCommand(name: 'phil:invoicing:remind', description: 'Sends each overdue invoice the reminder it is due')]
final readonly class RemindCommand
{
    public function __construct(
        private InvoiceDesk $desk,
    ) {
    }

    public function __invoke(
        OutputInterface $output,
        #[Option(description: 'How many reminders at most, 1 to 500.')]
        int $limit = InvoiceDesk::RUN_LIMIT,
    ): int {
        if ($limit < 1) {
            $output->writeln('The limit is 1 or more.');

            return Command::INVALID;
        }

        $run = $this->desk->remind($limit);

        foreach ($run->failed as $number => $reason) {
            $output->writeln(\sprintf('%s not reminded: %s', $number, $reason));
        }

        $output->writeln(\sprintf('%d reminded, %d failed.', \count($run->reminded), \count($run->failed)));

        return [] === $run->failed ? Command::SUCCESS : Command::FAILURE;
    }
}
