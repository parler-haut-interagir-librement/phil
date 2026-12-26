<?php

declare(strict_types=1);

namespace Phil\SecretsRotationBundle\Infrastructure\Console;

use DateTimeImmutable;
use Override;
use Phil\SecretsRotation\Exception\ForeignFailure;
use Phil\SecretsRotation\Exception\SecretsRotationExceptionInterface;
use Phil\SecretsRotation\Inventory;
use Phil\SecretsRotation\Rotator;
use Phil\SecretsRotation\SecretStatus;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Helper\Table;
use Symfony\Component\Console\Helper\TableCell;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Throwable;

/**
 *     bin/console phil:secrets-rotation:status.
 *
 * Where each secret of the inventory stands. It fails when a rotation is overdue or a ring does not read, for a monitor
 * to alert on. With --format=json, one object per secret: its numbers and dates, never a key.
 */
#[AsCommand(name: 'phil:secrets-rotation:status', description: 'Shows the age and rotation of every secret')]
final class StatusCommand extends Command
{
    private const int SECONDS_PER_DAY = 86_400;

    public function __construct(
        private readonly Rotator $rotator,
        private readonly Inventory $inventory,
    ) {
        parent::__construct();
    }

    #[Override]
    protected function configure(): void
    {
        $this->addOption('format', null, InputOption::VALUE_REQUIRED, 'txt, or json: one object per secret', 'txt');
    }

    #[Override]
    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        if ('json' === $input->getOption('format')) {
            return $this->json($output);
        }

        $table = new Table($output)->setHeaders(['Secret', 'Version', 'Age (days)', 'Due', 'Rotation', 'Keys', 'Compromised']);
        $overdue = false;
        $failed = false;

        foreach ($this->report() as $secret => $status) {
            if (!$status instanceof SecretStatus) {
                $failed = true;
                $table->addRow([$secret, new TableCell('unreadable: '.$status->getMessage(), ['colspan' => 6])]);

                continue;
            }

            $overdue = $overdue || $status->overdue;
            $table->addRow($this->row($status));
        }

        $table->render();

        foreach ($this->inventory->names() as $secret) {
            if ($this->inventory->get($secret)->outrunsRetirement()) {
                $output->writeln(\sprintf('<comment>%s: it rotates faster than its previous keys retire; its ring will fill and its rotations stop. Shorten retirement_window or lengthen max_age.</comment>', $secret));
            }
        }

        return $overdue || $failed ? Command::FAILURE : Command::SUCCESS;
    }

    private function json(OutputInterface $output): int
    {
        $secrets = [];

        foreach ($this->report() as $secret => $status) {
            $secrets[] = $status instanceof SecretStatus ? [
                'secret' => $status->secret,
                'initialized' => $status->initialized,
                'version' => $status->currentVersion,
                'age_days' => null === $status->ageInSeconds ? null : intdiv($status->ageInSeconds, self::SECONDS_PER_DAY),
                'due_at' => $status->dueAt?->format(DateTimeImmutable::ATOM),
                'due' => $status->due,
                'overdue' => $status->overdue,
                'rotation' => $status->inFlight?->value,
                'keys' => $status->keys,
                'compromised_keys' => $status->compromisedKeys,
            ] : ['secret' => (string) $secret, 'error' => $status->getMessage()];
        }

        $overdue = \in_array(true, array_column($secrets, 'overdue'), true);
        $output->writeln(json_encode(['secrets' => $secrets, 'overdue' => $overdue], \JSON_PRETTY_PRINT | \JSON_THROW_ON_ERROR), OutputInterface::OUTPUT_RAW);

        return $overdue || [] !== array_column($secrets, 'error') ? Command::FAILURE : Command::SUCCESS;
    }

    /**
     * Each secret read on its own, so that a damaged ring hides none of the others.
     *
     * @return array<SecretStatus|SecretsRotationExceptionInterface> by secret, a name of digits only as an integer
     */
    private function report(): array
    {
        $report = [];

        foreach ($this->inventory->names() as $secret) {
            try {
                $report[$secret] = $this->rotator->status($secret);
            } catch (Throwable $throwable) {
                $report[$secret] = ForeignFailure::of($secret, $throwable);
            }
        }

        return $report;
    }

    /**
     * @return list<int|string|null>
     */
    private function row(SecretStatus $status): array
    {
        if (!$status->initialized) {
            return [$status->secret, 'not initialized', '', '', '', '', ''];
        }

        $due = $status->dueAt instanceof DateTimeImmutable ? $status->dueAt->format('Y-m-d') : 'on demand';

        if ($status->overdue) {
            $due .= ' (overdue)';
        } elseif ($status->due) {
            $due .= ' (due)';
        }

        return [
            $status->secret,
            $status->currentVersion,
            intdiv((int) $status->ageInSeconds, self::SECONDS_PER_DAY),
            $due,
            $status->inFlight->value ?? '',
            $status->keys,
            $status->compromisedKeys,
        ];
    }
}
