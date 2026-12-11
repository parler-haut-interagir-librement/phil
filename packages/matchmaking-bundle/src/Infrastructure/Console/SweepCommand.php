<?php

declare(strict_types=1);

namespace Phil\MatchmakingBundle\Infrastructure\Console;

use Phil\MatchmakingBundle\Application\Matchmaking;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Attribute\Option;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * `phil:matchmaking:sweep`: expires the searches for partners whose expiry has come, reminds their authors before, and
 * lets lapse the applications past their deadline.
 * Scheduled with a lock, so that two sweeps never run at once. It writes counts only.
 */
#[AsCommand(name: 'phil:matchmaking:sweep', description: 'Expires the searches for partners past their expiry, reminds their authors before and lets overdue applications lapse')]
final readonly class SweepCommand
{
    public function __construct(
        private Matchmaking $matchmaking,
    ) {
    }

    public function __invoke(
        OutputInterface $output,
        #[Option(description: 'How many listings, and how many applications, at most: 1 to 1 000.')]
        int $limit = 100,
    ): int {
        $result = $this->matchmaking->sweep($limit);
        $output->writeln(\sprintf('%d expired, %d reminded, %d applications lapsed.', $result->expired, $result->reminded, $result->lapsed));

        return Command::SUCCESS;
    }
}
