<?php

declare(strict_types=1);

namespace Phil\ContentExpiry\Command;

use Phil\ContentExpiry\Contract\ContentInspector;
use Phil\ContentExpiry\Exception\ContentExpiryException;
use Phil\ContentExpiry\Expiration;
use Phil\ContentExpiry\ExpiryPlanner;
use Phil\ContentExpiry\Reminders;
use Phil\ContentExpiry\Rule\ExpiryRules;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Attribute\Option;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * The daily run; the actions at an expiry date are applied by the scheduler, not here.
 */
#[AsCommand(name: 'phil:content-expiry:run', description: 'Closes what was planned for deleted contents and sends the review reminders')]
final readonly class RunExpiryCommand
{
    public function __construct(
        private Expiration $expiration,
        private Reminders $reminders,
        private ExpiryPlanner $planner,
        private ContentInspector $inspector,
        private ExpiryRules $rules,
    ) {
    }

    public function __invoke(
        SymfonyStyle $io,
        #[Option('Also follow the contents already online whose kind has a rule')]
        bool $track = false,
        #[Option('How many reminders at most, from 1 to 1000')]
        int $limit = 100,
    ): int {
        if ($limit < 1 || $limit > 1000) {
            $io->getErrorStyle()->error('The limit is from 1 to 1000.');

            return Command::INVALID;
        }

        $refused = 0;

        if ($track) {
            $followed = 0;

            foreach ($this->rules->kinds() as $kind) {
                foreach ($this->inspector->online($kind) as $publication) {
                    try {
                        $this->planner->track($publication);
                        ++$followed;
                    } catch (ContentExpiryException $contentExpiryException) {
                        ++$refused;
                        $io->getErrorStyle()->warning($contentExpiryException->getMessage());
                    }
                }
            }

            $io->writeln(\sprintf('%d contents followed.', $followed));
        }

        $io->writeln(\sprintf('%d records of deleted contents closed.', $this->expiration->closeGone()));
        $report = $this->reminders->run($limit);
        $io->writeln(\sprintf('%d reminders sent, %d failed.', $report->sent, $report->failed));

        return 0 === $refused + $report->failed ? Command::SUCCESS : Command::FAILURE;
    }
}
