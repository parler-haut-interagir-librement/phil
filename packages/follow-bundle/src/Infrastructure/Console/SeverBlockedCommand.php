<?php

declare(strict_types=1);

namespace Phil\FollowBundle\Infrastructure\Console;

use Override;
use Phil\FollowBundle\Infrastructure\UserBlocks\SeverBlocked;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

/**
 *     bin/console phil:follow:sever-blocked --dry-run.
 *
 * To run once after `user_blocks` is set, for the blocks taken before. It says how many links it ends, never whose.
 */
#[AsCommand(name: 'phil:follow:sever-blocked', description: 'Ends the follows, relationships and requests between members one of whom blocks the other')]
final class SeverBlockedCommand extends Command
{
    public function __construct(
        private readonly SeverBlocked $sever,
    ) {
        parent::__construct();
    }

    #[Override]
    protected function configure(): void
    {
        $this->addOption('dry-run', null, InputOption::VALUE_NONE, 'Counts them and removes nothing');
    }

    #[Override]
    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $dryRun = true === $input->getOption('dry-run');
        $severed = ($this->sever)($dryRun);

        $output->writeln(\sprintf(
            '%s: %d follows, %d mutual relationships, %d requests.',
            $dryRun ? 'Between blocked members, nothing removed' : 'Removed between blocked members',
            $severed['follows'],
            $severed['mutuals'],
            $severed['requests'],
        ));

        return Command::SUCCESS;
    }
}
