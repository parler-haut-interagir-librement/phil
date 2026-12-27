<?php

declare(strict_types=1);

namespace Phil\EditorialCalendarBundle\Infrastructure\Console;

use Phil\EditorialCalendarBundle\Application\Publications;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Attribute\Option;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * Publishes what is scheduled and due; to run every minute or so.
 */
#[AsCommand(name: self::NAME, description: self::DESCRIPTION)]
final readonly class PublishCommand
{
    public const string NAME = 'phil:editorial-calendar:publish';

    public const string DESCRIPTION = 'Publishes the items and the batches of the editorial calendar whose moment has come';

    public function __construct(
        private Publications $publications,
    ) {
    }

    public function __invoke(SymfonyStyle $io, #[Option(description: 'How many items and batches to publish at most.')] int $limit = 100): int
    {
        if (!$this->publications->isAutomatic()) {
            $io->warning('No publisher is configured (phil_editorial_calendar.publisher): nothing goes out alone.');

            return Command::SUCCESS;
        }

        $report = $this->publications->publishDue($limit);
        $io->writeln(\sprintf('%d published, %d failed.', $report->published, $report->failed));

        if ($report->stopped) {
            $io->warning('A failure closed the entity manager: the rest waits for the next run.');
        }

        return 0 === $report->failed ? Command::SUCCESS : Command::FAILURE;
    }
}
