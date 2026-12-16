<?php

declare(strict_types=1);

namespace Phil\LodgingBundle\Infrastructure\Console;

use Phil\LodgingBundle\Application\Lodging;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * Purges the lodging data of the events that ended long enough ago, from a cron job when Symfony Scheduler is not used.
 */
#[AsCommand(name: 'phil:lodging:purge', description: 'Removes the stays and beds of the events that ended')]
final readonly class PurgeCommand
{
    public function __construct(
        private Lodging $lodging,
    ) {
    }

    public function __invoke(SymfonyStyle $io): int
    {
        $io->success(\sprintf('%d ended events purged.', \count($this->lodging->purgeEnded())));

        return Command::SUCCESS;
    }
}
