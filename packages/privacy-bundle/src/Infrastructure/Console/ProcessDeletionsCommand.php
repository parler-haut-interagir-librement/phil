<?php

declare(strict_types=1);

namespace Phil\PrivacyBundle\Infrastructure\Console;

use Override;
use Phil\PrivacyBundle\Application\AccountDeletion\AccountDeletions;
use Phil\PrivacyBundle\Application\Exception\ErasureIncomplete;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Contracts\Service\ResetInterface;
use Throwable;

/**
 *     bin/console phil:privacy:deletions.
 *
 * Runs the account deletions whose delay is over, for an application without a scheduler. It names requests by their
 * identifier and never the person, nor the text of an exception, which may quote them.
 *
 * A request that fails does not hold the others, nor does a purge of the expired exports. The services are reset after it, as Messenger does between two
 * messages: a database error closes the entity manager, which would fail every request after it.
 */
#[AsCommand(name: 'phil:privacy:deletions', description: 'Runs the account deletions whose delay is over')]
final class ProcessDeletionsCommand extends Command
{
    public const int BATCH = 100;

    public function __construct(
        private readonly AccountDeletions $deletions,
        private readonly ?ResetInterface $resetter = null,
    ) {
        parent::__construct();
    }

    #[Override]
    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $status = Command::SUCCESS;

        // First, so that nothing the deletions meet keeps an export past its time.
        try {
            $this->deletions->purgeExpiredExports();
        } catch (Throwable $throwable) {
            $output->writeln(\sprintf('expired exports: failed with %s', get_debug_type($throwable)));
            $status = Command::FAILURE;
            $this->resetter?->reset();
        }

        foreach ($this->deletions->due(self::BATCH) as $id) {
            try {
                $place = $this->deletions->advance($id);
                $output->writeln(\sprintf('%s: %s', $id, $place->value ?? 'unknown'));
            } catch (ErasureIncomplete $erasureIncomplete) {
                $output->writeln(\sprintf('%s: failed in %s', $id, implode(', ', array_keys($erasureIncomplete->failures))));
                $status = Command::FAILURE;
                $this->resetter?->reset();
            } catch (Throwable $throwable) {
                $output->writeln(\sprintf('%s: failed with %s', $id, get_debug_type($throwable)));
                $status = Command::FAILURE;
                $this->resetter?->reset();
            }
        }

        return $status;
    }
}
