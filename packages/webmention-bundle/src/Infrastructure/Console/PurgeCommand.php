<?php

declare(strict_types=1);

namespace Phil\WebmentionBundle\Infrastructure\Console;

use Phil\WebmentionBundle\Application\Retention;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * Erases the rejected and gone mentions past their retention: run it daily, from a scheduler or cron.
 */
#[AsCommand(name: 'phil:webmention:purge', description: 'Erases the rejected and gone Webmentions past their retention')]
final readonly class PurgeCommand
{
    public function __construct(
        private Retention $retention,
    ) {
    }

    public function __invoke(SymfonyStyle $io): int
    {
        $io->success(\sprintf('%d mentions erased.', $this->retention->purge()));

        return Command::SUCCESS;
    }
}
