<?php

declare(strict_types=1);

namespace Phil\ApiContractBundle\Infrastructure\Console;

use Phil\Idempotency\Store\DbalIdempotencyStore;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Output\OutputInterface;

/**
 *     bin/console phil:api-contract:purge-idempotency.
 *
 * An expired key is never read, but its row, with the response kept, stays in the table until this runs: to schedule,
 * once a day. Registered with the table alone: a cache pool forgets by itself.
 */
#[AsCommand(name: 'phil:api-contract:purge-idempotency', description: 'Deletes the expired idempotency keys')]
final readonly class PurgeIdempotencyCommand
{
    public function __construct(
        private DbalIdempotencyStore $store,
    ) {
    }

    public function __invoke(OutputInterface $output): int
    {
        $output->writeln(\sprintf('Expired idempotency keys deleted: %d.', $this->store->purge()));

        return Command::SUCCESS;
    }
}
