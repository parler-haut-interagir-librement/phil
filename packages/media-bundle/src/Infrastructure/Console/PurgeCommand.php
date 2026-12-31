<?php

declare(strict_types=1);

namespace Phil\MediaBundle\Infrastructure\Console;

use Override;
use Phil\MediaBundle\Application\MediaPurge;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 *     bin/console phil:media:purge [--limit=500].
 *
 * The purge of the schedule `phil_media`, run at once: the derived files of deleted media retried, at most `--limit`
 * media, then the stale public originals erased. It answers `1` while a deletion is left, tried in this run or not. From a cron job when Symfony Scheduler is not used.
 */
#[AsCommand(name: self::NAME, description: 'Deletes the orphaned derived files and the stale public originals')]
final class PurgeCommand extends Command
{
    public const string NAME = 'phil:media:purge';

    public function __construct(
        private readonly MediaPurge $purge,
    ) {
        parent::__construct();
    }

    #[Override]
    protected function configure(): void
    {
        $this->addOption('limit', null, InputOption::VALUE_REQUIRED, 'The most deleted media whose derived files are retried', (string) MediaPurge::LIMIT);
    }

    #[Override]
    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $limit = $input->getOption('limit');

        if (!\is_string($limit) || 1 !== preg_match('/^[1-9]\d{0,8}$/D', $limit)) {
            $io->error('The limit is a whole number of 1 or more.');

            return Command::INVALID;
        }

        $report = $this->purge->purge((int) $limit);
        $done = \sprintf('%d deleted media freed of their derived files, %d failed; %d stale public original(s) erased.', $report->derivedDeleted, $report->derivedFailed, $report->staleOriginals);

        if (0 === $report->derivedLeft) {
            $io->success($done);

            return Command::SUCCESS;
        }

        $io->warning([$done, \sprintf('%d deletion(s) still to do, the oldest asked on %s UTC.', $report->derivedLeft, $report->oldestLeft?->format('Y-m-d H:i') ?? '?')]);

        return Command::FAILURE;
    }
}
