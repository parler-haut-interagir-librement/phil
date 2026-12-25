<?php

declare(strict_types=1);

namespace Phil\ClassifiedsBundle\Infrastructure\Console;

use Phil\ClassifiedsBundle\Application\AdUpkeep;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Attribute\Option;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * Run every night by cron or a schedule. It writes a count only.
 */
#[AsCommand(name: 'phil:classifieds:purge', description: 'Deletes the ads that ended, kept past their retention, with their photos and responses')]
final readonly class PurgeCommand
{
    public function __construct(
        private AdUpkeep $upkeep,
    ) {
    }

    public function __invoke(
        OutputInterface $output,
        #[Option(description: 'How many ads at most: 1 to 1 000.')]
        int $limit = 100,
    ): int {
        $output->writeln(\sprintf('%d deleted.', $this->upkeep->purge($limit)));

        return Command::SUCCESS;
    }
}
