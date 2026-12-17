<?php

declare(strict_types=1);

namespace Phil\SecretsRotationBundle\Infrastructure\Console;

use DateTimeImmutable;
use Override;
use Phil\SecretsRotation\Rotator;
use Phil\SecretsRotation\SecretStatus;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Helper\Table;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

/**
 *     bin/console phil:secrets-rotation:status.
 *
 * Where each secret of the inventory stands. It fails when a rotation is overdue, for a monitor to alert on.
 */
#[AsCommand(name: 'phil:secrets-rotation:status', description: 'Shows the age and rotation of every secret')]
final class StatusCommand extends Command
{
    private const int SECONDS_PER_DAY = 86_400;

    public function __construct(
        private readonly Rotator $rotator,
    ) {
        parent::__construct();
    }

    #[Override]
    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $table = new Table($output)->setHeaders(['Secret', 'Version', 'Age (days)', 'Due', 'Rotation', 'Keys', 'Compromised']);
        $overdue = false;

        foreach ($this->rotator->report() as $status) {
            $overdue = $overdue || $status->overdue;
            $table->addRow($this->row($status));
        }

        $table->render();

        return $overdue ? Command::FAILURE : Command::SUCCESS;
    }

    /**
     * @return list<string>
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
            (string) $status->currentVersion,
            (string) intdiv((int) $status->ageInSeconds, self::SECONDS_PER_DAY),
            $due,
            $status->inFlight->value ?? '',
            (string) $status->keys,
            (string) $status->compromisedKeys,
        ];
    }
}
