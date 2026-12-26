<?php

declare(strict_types=1);

namespace Phil\PodcastBundle\Infrastructure\Console;

use Phil\PodcastBundle\Application\Downloads;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * Deletes the digests that told the listeners of the past days apart; to run once a day.
 */
#[AsCommand(name: self::NAME, description: 'Deletes the listener digests of the days that ended; the download counts stay')]
final readonly class PurgeCommand
{
    public const string NAME = 'phil:podcast:purge';

    public function __construct(
        private Downloads $downloads,
    ) {
    }

    public function __invoke(SymfonyStyle $io): int
    {
        $io->success(\sprintf('%d digests deleted.', $this->downloads->purge()));

        return Command::SUCCESS;
    }
}
