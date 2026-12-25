<?php

declare(strict_types=1);

namespace Phil\CarpoolBundle\Infrastructure\Console;

use Phil\CarpoolBundle\Application\CarpoolEvents;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * Deletes the carpool of the events that ended long enough ago, from a cron job when Symfony Scheduler is not used.
 */
#[AsCommand(name: self::NAME, description: self::DESCRIPTION)]
final readonly class PurgeCommand
{
    public const string NAME = 'phil:carpool:purge';

    public const string DESCRIPTION = 'Deletes the rides, requests and waiting lists of the events that ended';

    public function __construct(
        private CarpoolEvents $events,
    ) {
    }

    public function __invoke(SymfonyStyle $io): int
    {
        $io->success(\sprintf('%d ended events purged.', \count($this->events->purgeEnded())));

        return Command::SUCCESS;
    }
}
