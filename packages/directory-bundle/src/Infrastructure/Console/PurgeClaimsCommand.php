<?php

declare(strict_types=1);

namespace Phil\DirectoryBundle\Infrastructure\Console;

use Phil\DirectoryBundle\Application\Claim\Claims;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * Run every night by cron or a schedule. It writes a count only.
 */
#[AsCommand(name: 'phil:directory:purge-claims', description: 'Deletes the proofs of the claims answered long enough ago; the answer and its date stay')]
final readonly class PurgeClaimsCommand
{
    public function __construct(
        private Claims $claims,
    ) {
    }

    public function __invoke(SymfonyStyle $io): int
    {
        $io->success(\sprintf('%d claim proofs deleted.', $this->claims->forgetAnswered()));

        return Command::SUCCESS;
    }
}
