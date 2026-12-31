<?php

declare(strict_types=1);

namespace Phil\AvailabilityBundle\Infrastructure\Console;

use Phil\AvailabilityBundle\Application\HolidayFeeds;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * Reads the feeds of holidays that are due, from a cron job when Symfony Scheduler is not used. It fails when one could
 * not be read, after the others.
 */
#[AsCommand(name: self::NAME, description: self::DESCRIPTION)]
final readonly class RefreshHolidaysCommand
{
    public const string NAME = 'phil:availability:refresh-holidays';

    public const string DESCRIPTION = 'Reads the feeds of holidays that are due';

    public function __construct(
        private HolidayFeeds $feeds,
    ) {
    }

    public function __invoke(SymfonyStyle $io): int
    {
        $failed = $this->feeds->refreshDue();

        if ($failed > 0) {
            $io->error(\sprintf('Feeds that could not be read: %d. The log names them; their last holidays are kept.', $failed));

            return Command::FAILURE;
        }

        $io->success('The feeds of holidays are up to date.');

        return Command::SUCCESS;
    }
}
