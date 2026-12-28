<?php

declare(strict_types=1);

namespace Phil\ContentTransferBundle\Infrastructure\Console;

use DateInterval;
use Phil\ContentTransferBundle\Application\ContentTransfers;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * `phil:content-transfer:purge`, to run every day: deletes the packages and the receipts older than the retention.
 */
#[AsCommand(name: self::NAME, description: 'Deletes the packages of content and the receipts older than the retention')]
final readonly class PurgeCommand
{
    public const string NAME = 'phil:content-transfer:purge';

    public function __construct(
        private ContentTransfers $transfers,
        private int $retentionDays,
    ) {
    }

    public function __invoke(SymfonyStyle $io): int
    {
        $io->success(\sprintf('%d receipts deleted.', $this->transfers->purge(new DateInterval(\sprintf('P%dD', $this->retentionDays)))));

        return Command::SUCCESS;
    }
}
