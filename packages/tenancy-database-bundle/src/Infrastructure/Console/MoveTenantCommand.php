<?php

declare(strict_types=1);

namespace Phil\TenancyDatabaseBundle\Infrastructure\Console;

use Override;
use Phil\TenancyBundle\Domain\Placement\Placement;
use Phil\TenancyBundle\Domain\ValueObject\TenantId;
use Phil\TenancyDatabaseBundle\Domain\Exception\TenantNotCopyable;
use Phil\TenancyDatabaseBundle\Domain\Exception\TenantNotMoved;
use Phil\TenancyDatabaseBundle\Domain\Exception\TenantNotPurged;
use Phil\TenancyDatabaseBundle\Infrastructure\Move\MoveReport;
use Phil\TenancyDatabaseBundle\Infrastructure\Move\MoveStop;
use Phil\TenancyDatabaseBundle\Infrastructure\Move\TenantMover;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Command\SignalableCommandInterface;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\SignalRegistry\SignalRegistry;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 *     bin/console phil:tenancy:database:move <tenant> <shared|database> [--keep-source | --purge=<shared|database>].
 *
 * Moves a tenant to the shared database or to a database of its own, which must exist and be migrated: its rows are
 * copied, verified, and its placement changed, or the move is rolled back and the tenant stays where it was. A tenant
 * already there, left suspended by a move that was interrupted, is resumed.
 *
 * With `--purge`, nothing moves: the rows the tenant left in the database it came from are deleted. The target is the
 * database it lives in now.
 *
 * SIGINT and SIGTERM stop a move: it is rolled back, or finished once the tenant lives in the target. The exit code is
 * then 128 plus the signal, either way.
 */
#[AsCommand(name: 'phil:tenancy:database:move', description: 'Moves a tenant to the shared database or to one of its own, verified, or rolled back')]
final class MoveTenantCommand extends Command implements SignalableCommandInterface
{
    private const int SIGINT = 2;

    private const int SIGTERM = 15;

    private ?MoveStop $stop = null;

    public function __construct(
        private readonly TenantMover $mover,
    ) {
        parent::__construct();
    }

    #[Override]
    protected function configure(): void
    {
        $this
            ->addArgument('tenant', InputArgument::REQUIRED, 'The reference of the tenant')
            ->addArgument('target', InputArgument::REQUIRED, '"shared", or the name of the dedicated database')
            ->addOption('keep-source', null, InputOption::VALUE_NONE, 'Leaves the rows of the tenant in the database it leaves')
            ->addOption('purge', null, InputOption::VALUE_REQUIRED, 'Moves nothing: deletes the rows the tenant, which lives in the target, left in this former database');
    }

    #[Override]
    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $tenant = TenantId::fromString($this->argument($input, 'tenant'));
        $placement = $this->placement($this->argument($input, 'target'));
        $former = $input->getOption('purge');
        $this->stop = new MoveStop();
        $stop = $this->stop;

        try {
            if (\is_string($former)) {
                $this->stop = null;
                $this->purge($tenant, $placement, $this->placement($former), new SymfonyStyle($input, $output));

                return Command::SUCCESS;
            }

            $this->report($this->mover->move($tenant, $placement, true === $input->getOption('keep-source'), $stop), $output);
            $signal = $stop->signal();

            return null === $signal ? Command::SUCCESS : 128 + $signal;
        } catch (TenantNotMoved|TenantNotCopyable|TenantNotPurged $refusal) {
            $output->writeln('<error>✗</error> '.$refusal->getMessage());
            $signal = $stop->signal();

            return null === $signal ? Command::FAILURE : 128 + $signal;
        } finally {
            $this->stop = null;
        }
    }

    /**
     * SIGINT and SIGTERM, when the `pcntl` extension lets the console catch them.
     *
     * @return list<int>
     */
    #[Override]
    public function getSubscribedSignals(): array
    {
        return SignalRegistry::isSupported() ? [self::SIGINT, self::SIGTERM] : [];
    }

    /**
     * While a tenant moves, asks the move to stop and carries on, so that the command waits for its end and reports;
     * otherwise leaves the signal to the console.
     */
    #[Override]
    public function handleSignal(int $signal, int|false $previousExitCode = 0): int|false
    {
        if (!$this->stop instanceof MoveStop) {
            return $previousExitCode;
        }

        $this->stop->request($signal);

        return false;
    }

    private function report(MoveReport $report, OutputInterface $output): void
    {
        $tenant = $report->tenant->value;

        if (!$report->moved()) {
            $output->writeln(\sprintf('The tenant "%s" lives in %s already.', $tenant, $report->to->toString()));

            if ($report->resumed) {
                $output->writeln('<info>✓</info> A move that was interrupted had left it suspended: it is resumed. Delete the rows it may have left in its former database with --purge.');
            }

            return;
        }

        $this->rows($report->rows, $output);
        $output->writeln(\sprintf('<info>✓</info> The tenant "%s" moved from %s to %s%s.', $tenant, $report->from->toString(), $report->to->toString(), $report->sourcePurged ? '' : '; its rows are still in '.$report->from->toString()));

        if ([] !== $report->leftovers) {
            $output->writeln(\sprintf('<comment>!</comment> Rows were written to %s as it was emptied: copy what you need of them, then delete them with --purge=%s.', $report->from->toString(), $report->from->toString()));
            $this->rows($report->leftovers, $output);
        }
    }

    private function purge(TenantId $tenant, Placement $current, Placement $former, SymfonyStyle $output): void
    {
        $deleted = $this->mover->purge($tenant, $current, $former, function (array $missing) use ($current, $former, $output): bool {
            $output->writeln(\sprintf('These rows of %s are not in %s, deleted there since or never copied:', $former->toString(), $current->toString()));
            $this->rows($missing, $output);

            // Without interaction, the default answer: nothing is deleted.
            return $output->confirm('Delete them for good?', false);
        });

        $this->rows($deleted, $output);
        $output->writeln(\sprintf('<info>✓</info> The rows of the tenant "%s" were deleted from %s.', $tenant->value, $former->toString()));
    }

    /**
     * @param array<string, int> $rows
     */
    private function rows(array $rows, OutputInterface $output): void
    {
        foreach ($rows as $table => $count) {
            $output->writeln(\sprintf('  %s: %d rows', $table, $count));
        }
    }

    private function placement(string $name): Placement
    {
        return 'shared' === $name ? Placement::shared() : Placement::dedicated($name);
    }

    private function argument(InputInterface $input, string $name): string
    {
        $value = $input->getArgument($name);

        return \is_string($value) ? $value : '';
    }
}
