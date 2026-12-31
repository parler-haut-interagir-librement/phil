<?php

declare(strict_types=1);

namespace Phil\ForumBundle\Infrastructure\Console;

use Phil\ForumBundle\Application\ForumMaintenance;
use Phil\ForumBundle\Domain\Exception\InvalidForum;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Attribute\Option;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * Runs the forum's maintenance once: the timers fallen due, the archiving of inactive threads and the refresh of the
 * Hot keys still decaying, each in a bounded batch. A cron line or a schedule of the application runs it every few
 * minutes; the options run one part only.
 */
#[AsCommand(name: self::NAME, description: self::DESCRIPTION)]
final readonly class MaintainCommand
{
    public const string NAME = 'phil:forum:maintain';

    public const string DESCRIPTION = 'Runs the timers fallen due, archives the inactive threads, refreshes the Hot keys and empties the merged threads';

    public function __construct(
        private ForumMaintenance $maintenance,
    ) {
    }

    public function __invoke(
        SymfonyStyle $io,
        #[Option(description: 'Runs the timers only')]
        bool $timers = false,
        #[Option(description: 'Archives the inactive threads only')]
        bool $archive = false,
        #[Option(description: 'Refreshes the Hot keys only')]
        bool $keys = false,
        #[Option(description: 'Empties the threads merged before 0.4 only')]
        bool $merged = false,
        #[Option(description: 'The most threads each part handles, 1 to 1000')]
        int $limit = 500,
    ): int {
        $all = !$timers && !$archive && !$keys && !$merged;

        try {
            $ran = $all || $timers ? $this->maintenance->runTimers($limit) : 0;
            $archived = $all || $archive ? $this->maintenance->archiveInactive($limit) : 0;
            $refreshed = $all || $keys ? $this->maintenance->refreshKeys($limit) : 0;
            $emptied = $all || $merged ? $this->maintenance->emptyMerged($limit) : 0;
        } catch (InvalidForum $invalidForum) {
            $io->error($invalidForum->getMessage());

            return Command::INVALID;
        }

        $io->success(\sprintf('%d timers run, %d threads archived, %d Hot keys refreshed, %d merged threads emptied.', $ran, $archived, $refreshed, $emptied));

        return Command::SUCCESS;
    }
}
