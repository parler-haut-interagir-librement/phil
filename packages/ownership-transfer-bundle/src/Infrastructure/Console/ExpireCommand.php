<?php

declare(strict_types=1);

namespace Phil\OwnershipTransferBundle\Infrastructure\Console;

use Phil\OwnershipTransfer\OwnershipTransfers;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * Ends the offers whose time ran out, from a cron job when Symfony Scheduler is not used.
 */
#[AsCommand(name: self::NAME, description: 'Ends the ownership offers whose time ran out')]
final readonly class ExpireCommand
{
    public const string NAME = 'phil:ownership-transfer:expire';

    public function __construct(
        private OwnershipTransfers $transfers,
    ) {
    }

    public function __invoke(SymfonyStyle $io): int
    {
        $io->success(\sprintf('%d offers expired.', $this->transfers->expire()));

        return Command::SUCCESS;
    }
}
