<?php

declare(strict_types=1);

namespace Phil\UserBlocksBundle\Infrastructure\Console;

use Phil\UserBlocks\UserBlocks;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * Removes the measures and keyword filters that ended, from a cron job when Symfony Scheduler is not used.
 */
#[AsCommand(name: 'phil:user-blocks:purge', description: 'Removes the measures and keyword filters that ended')]
final readonly class PurgeCommand
{
    public function __construct(
        private UserBlocks $userBlocks,
    ) {
    }

    public function __invoke(SymfonyStyle $io): int
    {
        $io->success(\sprintf('%d ended measures and filters removed.', $this->userBlocks->purgeExpired()));

        return Command::SUCCESS;
    }
}
