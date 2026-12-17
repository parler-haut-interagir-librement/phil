<?php

declare(strict_types=1);

namespace Phil\SecretsRotationBundle\Infrastructure\Console;

use Override;
use Phil\SecretsRotation\Exception\SecretsRotationExceptionInterface;
use Phil\SecretsRotation\Key;
use Phil\SecretsRotation\KeyRing;
use Phil\SecretsRotation\Rotator;
use Phil\SecretsRotation\Step;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

/**
 *     bin/console phil:secrets-rotation:rotate remember-me                  # a rotation now, as far as it can go
 *     bin/console phil:secrets-rotation:rotate payments --step=stage        # the pending key was placed.
 *
 * Without a step, a rotation starts before its due date and goes as far as `advance()` takes it; a secret whose new
 * key waits to be placed, or for its propagation delay, is taken further by later steps or by the daily schedule.
 */
#[AsCommand(name: 'phil:secrets-rotation:rotate', description: 'Rotates a secret, or takes one step of its rotation')]
final class RotateCommand extends Command
{
    private const array STEPS = ['create', 'stage', 'test', 'promote', 'retire'];

    public function __construct(
        private readonly Rotator $rotator,
    ) {
        parent::__construct();
    }

    #[Override]
    protected function configure(): void
    {
        $this
            ->addArgument('secret', InputArgument::REQUIRED, 'The secret to rotate')
            ->addOption('step', null, InputOption::VALUE_REQUIRED, 'One step only: '.implode(', ', self::STEPS));
    }

    #[Override]
    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        /** @var string $secret */
        $secret = $input->getArgument('secret');
        $step = $input->getOption('step');

        if (null !== $step && !\in_array($step, self::STEPS, true)) {
            $output->writeln(\sprintf('<error>The step is one of %s.</error>', implode(', ', self::STEPS)));

            return Command::INVALID;
        }

        try {
            return $this->rotate($secret, $step, $output);
        } catch (SecretsRotationExceptionInterface $secretsRotationException) {
            $output->writeln(\sprintf('<error>%s</error>', $secretsRotationException->getMessage()));

            return Command::FAILURE;
        }
    }

    private function rotate(string $secret, ?string $step, OutputInterface $output): int
    {
        if ('test' === $step) {
            $report = $this->rotator->test($secret);
            $output->writeln(\sprintf('%s: key %d %s', $secret, $report->version, $report->passed() ? 'passed its tests' : 'was refused: '.$report->summary()));

            return $report->passed() ? Command::SUCCESS : Command::FAILURE;
        }

        if (null === $step) {
            $this->rotator->create($secret);
            $advance = $this->rotator->advance($secret);
            $output->writeln($this->describe($advance->ring, $advance->reason));

            return $advance->took(Step::Refused) ? Command::FAILURE : Command::SUCCESS;
        }

        $ring = match ($step) {
            'create' => $this->rotator->create($secret),
            'stage' => $this->rotator->stage($secret),
            'promote' => $this->rotator->promote($secret),
            default => $this->rotator->retire($secret),
        };
        $output->writeln($this->describe($ring, null));

        return Command::SUCCESS;
    }

    private function describe(KeyRing $ring, ?string $reason): string
    {
        $inFlight = $ring->inFlight();
        $rotation = $inFlight instanceof Key ? \sprintf('; key %d is %s', $inFlight->version, $inFlight->state->value) : '';
        $why = null === $reason ? '' : ' ('.$reason.')';

        return \sprintf('%s: version %d signs%s%s', $ring->secret, $ring->current()->version, $rotation, $why);
    }
}
