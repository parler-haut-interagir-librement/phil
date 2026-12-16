<?php

declare(strict_types=1);

namespace Phil\DigitalDownloadsBundle\Infrastructure\Console;

use Phil\DigitalDownloads\Giveaways;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * Removes the requests for free products never confirmed whose link has expired, so that an address that never
 * confirmed is not kept: once a day, from a cron job or Symfony Scheduler.
 */
#[AsCommand(name: self::NAME, description: 'Removes the requests for free products never confirmed whose link has expired')]
final readonly class PurgeCommand
{
    public const string NAME = 'phil:digital-downloads:purge';

    public function __construct(
        private Giveaways $giveaways,
    ) {
    }

    public function __invoke(SymfonyStyle $io): int
    {
        $io->success(\sprintf('%d requests removed.', $this->giveaways->purge()));

        return Command::SUCCESS;
    }
}
