<?php

declare(strict_types=1);

namespace Phil\AvailabilityBundle\Infrastructure\Console;

use Phil\AvailabilityBundle\Application\AvailabilityPurge;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * The purge, from a cron job when Symfony Scheduler is not used.
 */
#[AsCommand(name: self::NAME, description: self::DESCRIPTION)]
final readonly class PurgeCommand
{
    public const string NAME = 'phil:availability:purge';

    public const string DESCRIPTION = 'Removes the absences and the special dates no longer kept';

    public function __construct(
        private AvailabilityPurge $purge,
    ) {
    }

    public function __invoke(SymfonyStyle $io): int
    {
        $removed = $this->purge->run();
        $io->success(\sprintf('Absences removed: %d. Special dates removed: %d.', $removed['absences'], $removed['dates']));

        return Command::SUCCESS;
    }
}
