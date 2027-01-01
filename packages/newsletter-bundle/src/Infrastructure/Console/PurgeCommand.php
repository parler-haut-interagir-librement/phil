<?php

declare(strict_types=1);

namespace Phil\NewsletterBundle\Infrastructure\Console;

use Phil\NewsletterBundle\Application\Handler\PurgeExpiredHandler;
use Phil\NewsletterBundle\Application\Retention;
use Symfony\Component\Console\Attribute\Argument;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * Does what the schedule `newsletter` does each hour, for an application without the Scheduler: to run each day.
 */
#[AsCommand('phil:newsletter:purge', 'Deletes the subscriptions nobody confirmed or left long enough ago, and the messages and clicks of each person kept long enough')]
final readonly class PurgeCommand
{
    public function __construct(
        private Retention $retention,
    ) {
    }

    public function __invoke(SymfonyStyle $io, #[Argument('What is deleted at most, of each kind')] int $limit = PurgeExpiredHandler::LIMIT): int
    {
        $deleted = $this->retention->purge($limit);
        $io->success(\sprintf('Deleted: %d unconfirmed subscriptions, %d ended subscriptions, %d messages, %d clicks.', $deleted['subscriptions'], $deleted['ended'], $deleted['messages'], $deleted['clicks']));

        return Command::SUCCESS;
    }
}
