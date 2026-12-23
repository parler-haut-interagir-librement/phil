<?php

declare(strict_types=1);

namespace Phil\NewsletterBundle\Infrastructure\Console;

use Phil\NewsletterBundle\Application\Consents;
use Symfony\Component\Console\Attribute\Argument;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * Deletes the consent histories withdrawn longer ago than `consent.proof_years`, to run each day.
 */
#[AsCommand('phil:newsletter:purge-consents', 'Deletes the consent histories no longer needed as proof')]
final readonly class PurgeConsentsCommand
{
    public function __construct(
        private Consents $consents,
    ) {
    }

    public function __invoke(SymfonyStyle $io, #[Argument('The histories deleted at most')] int $limit = 1000): int
    {
        $io->success(\sprintf('%d consent histories were deleted.', $this->consents->purge($limit)));

        return Command::SUCCESS;
    }
}
