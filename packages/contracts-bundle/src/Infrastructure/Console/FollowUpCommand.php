<?php

declare(strict_types=1);

namespace Phil\ContractsBundle\Infrastructure\Console;

use Doctrine\ORM\EntityManagerInterface;
use Phil\ContractsBundle\Application\FollowUp;
use Psr\Clock\ClockInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * Run once a day, by cron or Symfony Scheduler. No request flushes around a command: it flushes itself, or the new
 * links sent to signers would open nothing.
 */
#[AsCommand(name: 'phil:contracts:follow-up', description: 'Reminds the signers, records the expiries and tells the contracts that end soon')]
final readonly class FollowUpCommand
{
    public function __construct(
        private FollowUp $followUp,
        private ClockInterface $clock,
        private EntityManagerInterface $entityManager,
    ) {
    }

    public function __invoke(SymfonyStyle $io): int
    {
        $now = $this->clock->now();
        $expired = $this->followUp->expireOverdue($now);
        $reminded = $this->followUp->remindSigners($now);
        $ending = $this->followUp->remindEndings($now);
        $this->entityManager->flush();
        $io->success(\sprintf('%d signers reminded, %d contracts expired, %d endings told.', $reminded, $expired, $ending));

        return Command::SUCCESS;
    }
}
