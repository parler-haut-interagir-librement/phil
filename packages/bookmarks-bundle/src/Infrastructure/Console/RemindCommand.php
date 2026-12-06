<?php

declare(strict_types=1);

namespace Phil\BookmarksBundle\Infrastructure\Console;

use Phil\BookmarksBundle\Application\Reminders;
use Phil\BookmarksBundle\Domain\Exception\InvalidBookmark;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Attribute\Option;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * Sends the bookmark reminders that are due, in one bounded batch. A cron line or a schedule of the application runs it
 * every few minutes, one at a time.
 */
#[AsCommand(name: self::NAME, description: self::DESCRIPTION)]
final readonly class RemindCommand
{
    public const string NAME = 'phil:bookmarks:remind';

    public const string DESCRIPTION = 'Sends the bookmark reminders that are due';

    public function __construct(
        private Reminders $reminders,
    ) {
    }

    public function __invoke(
        SymfonyStyle $io,
        #[Option(description: 'The most reminders sent, 1 to 1000')]
        int $limit = Reminders::DEFAULT_LIMIT,
    ): int {
        try {
            $sent = $this->reminders->sendDue($limit);
        } catch (InvalidBookmark $invalidBookmark) {
            $io->error($invalidBookmark->getMessage());

            return Command::INVALID;
        }

        $io->success(\sprintf('%d reminders sent.', $sent));

        return Command::SUCCESS;
    }
}
