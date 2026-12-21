<?php

declare(strict_types=1);

namespace Phil\DelegatedAccountsBundle\Infrastructure\Console;

use DateInterval;
use Phil\DelegatedAccountsBundle\Infrastructure\Doctrine\DbalActingStore;
use Psr\Clock\ClockInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * Forgets the acting chains saved longer ago than the configured lifetime: a session that outlived it acts again for
 * the signed-in account, which may switch anew. Run it daily, from cron or the Scheduler.
 */
#[AsCommand(name: 'phil:delegated-accounts:purge-sessions', description: 'Forgets the accounts acted for by sessions older than the configured lifetime')]
final readonly class PurgeSessionsCommand
{
    public function __construct(
        private DbalActingStore $sessions,
        private ClockInterface $clock,
        private DateInterval $lifetime,
    ) {
    }

    public function __invoke(SymfonyStyle $io): int
    {
        $forgotten = $this->sessions->purge($this->clock->now()->sub($this->lifetime));
        $io->success(\sprintf('%d acting chain(s) forgotten.', $forgotten));

        return Command::SUCCESS;
    }
}
