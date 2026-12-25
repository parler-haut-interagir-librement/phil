<?php

declare(strict_types=1);

namespace Phil\ClassifiedsBundle\Infrastructure\Console;

use Phil\ClassifiedsBundle\Application\AdUpkeep;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Attribute\Option;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * Run every hour or so by cron or a schedule. It writes counts only.
 */
#[AsCommand(name: 'phil:classifieds:sweep', description: 'Expires the ads past their expiry and reminds their authors before')]
final readonly class SweepCommand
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
        $result = $this->upkeep->sweep($limit);
        $output->writeln(\sprintf('%d expired, %d reminded.', $result->expired, $result->reminded));

        return Command::SUCCESS;
    }
}
