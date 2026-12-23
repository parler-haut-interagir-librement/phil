<?php

declare(strict_types=1);

namespace Phil\UserSecretsBundle\Infrastructure\Console;

use Override;
use Phil\UserSecretsBundle\Application\SecretVerification;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

/**
 *     bin/console phil:user-secrets:verify --batch=500.
 *
 * Opens every secret without writing anything, and names those that do not open by owner, name and key; it fails when
 * there is one. A KMS that does not answer makes every secret of its keys unreadable.
 */
#[AsCommand(name: 'phil:user-secrets:verify', description: 'Opens every user secret, writing nothing, and lists those that do not open')]
final class VerifySecretsCommand extends Command
{
    public function __construct(
        private readonly SecretVerification $verification,
    ) {
        parent::__construct();
    }

    #[Override]
    protected function configure(): void
    {
        $this->addOption('batch', null, InputOption::VALUE_REQUIRED, 'How many secrets are read at once', '100');
    }

    #[Override]
    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $batch = filter_var($input->getOption('batch'), \FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);

        if (!\is_int($batch)) {
            $output->writeln('The batch is a whole number of at least 1.');

            return Command::INVALID;
        }

        $report = $this->verification->verify($batch);
        $output->writeln(\sprintf('%d secrets open.', $report->readable));

        if ([] === $report->unreadable) {
            return Command::SUCCESS;
        }

        $output->writeln(\sprintf('%d secrets do not open:', \count($report->unreadable)));

        foreach ($report->unreadable as $secret) {
            $output->writeln(\sprintf('  %s / %s (%s)', $secret['owner']->value, $secret['name']->value, $secret['keyId']));
        }

        return Command::FAILURE;
    }
}
