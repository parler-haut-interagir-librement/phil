<?php

declare(strict_types=1);

namespace Phil\FormsBundle\Infrastructure\Console;

use Override;
use Phil\FormsBundle\Application\Retention;
use Phil\FormsBundle\Domain\Contract\EntryAttachments;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

/**
 *     bin/console phil:forms:purge --batch=500.
 *
 * Run every night by cron or a schedule: the entries whose retention is over are deleted, a batch at a time until
 * none is left, then the personal links that expired, then the attached files still waiting to be — one whose deletion failed, or whose entry left in a
 * transaction of the application. A file that still cannot be deleted fails the command, and is tried again the next
 * time.
 */
#[AsCommand(name: 'phil:forms:purge', description: 'Deletes the form entries kept past their retention')]
final class PurgeEntriesCommand extends Command
{
    public function __construct(
        private readonly Retention $retention,
        private readonly ?EntryAttachments $attachments = null,
    ) {
        parent::__construct();
    }

    #[Override]
    protected function configure(): void
    {
        $this->addOption('batch', null, InputOption::VALUE_REQUIRED, 'How many entries to delete at once', '500');
    }

    #[Override]
    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $batch = $input->getOption('batch');

        if (!\is_string($batch) || 1 !== preg_match('/^[1-9]\d{0,5}$/D', $batch)) {
            $output->writeln('<error>The batch is a whole number from 1 to 999999.</error>');

            return Command::INVALID;
        }

        $output->writeln(\sprintf('%d entry(ies) deleted.', $this->inBatches($this->retention->purge(...), (int) $batch)));
        $links = $this->inBatches($this->retention->purgeLinks(...), (int) $batch);

        if ($links > 0) {
            $output->writeln(\sprintf('%d expired personal link(s) deleted.', $links));
        }

        if (!$this->attachments instanceof EntryAttachments) {
            return Command::SUCCESS;
        }

        $left = $this->attachments->clean();

        if ($left > 0) {
            $output->writeln(\sprintf('<error>%d attached file(s) could not be deleted; the next run tries again.</error>', $left));

            return Command::FAILURE;
        }

        return Command::SUCCESS;
    }

    /**
     * @param callable(int): int $purge
     */
    private function inBatches(callable $purge, int $batch): int
    {
        $total = 0;

        do {
            $deleted = $purge($batch);
            $total += $deleted;
        } while ($deleted === $batch);

        return $total;
    }
}
