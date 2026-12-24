<?php

declare(strict_types=1);

namespace Phil\AuditBundle\Infrastructure\Console;

use Override;
use Phil\AuditBundle\Application\Purging;
use Phil\AuditBundle\Domain\Chain\Purge;
use Phil\AuditBundle\Domain\Exception\UnreadableAnchors;
use Phil\Ddd\Exception\InvalidValue;
use Psr\Clock\ClockInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

/**
 *     bin/console phil:audit:purge [--older-than=P7Y] [--dry-run].
 *
 * Removes whole the segments whose last row is older than the retention, each once an anchor holds its first row and
 * its head. A segment old enough that no anchor holds is kept and said, and the command fails: run
 * `phil:audit:anchor`, then purge again. Anchors that cannot be read fail it, and nothing is removed without them.
 */
#[AsCommand(name: 'phil:audit:purge', description: 'Removes the segments of the audit trail older than the retention, keeping their anchors')]
final class PurgeCommand extends Command
{
    /**
     * @param string|null $olderThan the retention of the configuration, an ISO 8601 duration
     */
    public function __construct(
        private readonly Purging $purging,
        private readonly ClockInterface $clock,
        private readonly ?string $olderThan,
    ) {
        parent::__construct();
    }

    #[Override]
    protected function configure(): void
    {
        $this->addOption('older-than', null, InputOption::VALUE_REQUIRED, 'The retention, an ISO 8601 duration such as P7Y; the configured one by default');
        $this->addOption('dry-run', null, InputOption::VALUE_NONE, 'Says what would be purged, and purges nothing');
    }

    #[Override]
    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $duration = $input->getOption('older-than');
        $duration = \is_string($duration) ? $duration : $this->olderThan;

        if (null === $duration) {
            $output->writeln('No retention: set phil_audit.purge.older_than or pass --older-than.');

            return Command::INVALID;
        }

        try {
            $before = $this->clock->now()->sub(Purge::retention($duration));
        } catch (InvalidValue $invalidValue) {
            $output->writeln($invalidValue->getMessage());

            return Command::INVALID;
        }

        $dryRun = true === $input->getOption('dry-run');
        $kept = 0;

        try {
            $purges = $this->purging->purge($before, $dryRun);
        } catch (UnreadableAnchors $unreadableAnchors) {
            $output->writeln($unreadableAnchors->getMessage().' Nothing more was purged.', OutputInterface::OUTPUT_RAW);

            return Command::FAILURE;
        }

        foreach ($purges as $segment => $purge) {
            if ($purge instanceof Purge) {
                $output->writeln(\sprintf('%s: rows %d to %d %s', $segment, $purge->firstSequence, $purge->headSequence, $dryRun ? 'would be purged' : 'purged'));

                continue;
            }

            ++$kept;
            $output->writeln(\sprintf('%s: kept, no anchor holds its first row and its head', $segment));
        }

        if ($kept > 0) {
            $output->writeln(\sprintf('%d segment(s) kept: run phil:audit:anchor, then purge again.', $kept));

            return Command::FAILURE;
        }

        return Command::SUCCESS;
    }
}
