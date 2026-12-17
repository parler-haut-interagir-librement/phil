<?php

declare(strict_types=1);

namespace Phil\ExpensesBundle\Infrastructure\Console;

use Doctrine\ORM\EntityManagerInterface;
use Phil\ExpensesBundle\Application\Expenses;
use Psr\Clock\ClockInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * Run once a day, by cron or Symfony Scheduler. No request flushes around a command: it flushes itself.
 */
#[AsCommand(name: 'phil:expenses:repeat', description: 'Makes the new drafts of the repeating expense claims that are due')]
final readonly class RepeatCommand
{
    public function __construct(
        private Expenses $expenses,
        private ClockInterface $clock,
        private EntityManagerInterface $entityManager,
        private int $batch,
    ) {
    }

    public function __invoke(SymfonyStyle $io): int
    {
        $drafted = $this->expenses->draftRepeats($this->clock->now(), $this->batch);
        $this->entityManager->flush();
        $io->success(\sprintf('%d repeating claims drafted.', $drafted));

        return Command::SUCCESS;
    }
}
