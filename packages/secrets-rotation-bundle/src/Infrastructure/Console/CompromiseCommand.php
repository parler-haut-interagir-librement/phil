<?php

declare(strict_types=1);

namespace Phil\SecretsRotationBundle\Infrastructure\Console;

use Override;
use Phil\SecretsRotation\Exception\SecretsRotationExceptionInterface;
use Phil\SecretsRotation\KeyRing;
use Phil\SecretsRotation\Rotator;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 *     bin/console phil:secrets-rotation:compromise remember-me              # its current key leaked
 *     bin/console phil:secrets-rotation:compromise remember-me --whole-ring # every key it holds is known
 *     bin/console phil:secrets-rotation:compromise --all --force            # the server itself was breached.
 *
 * Another key signs at once, with no propagation delay: what the compromised keys signed is refused from then on, so
 * the command asks first, unless --force.
 */
#[AsCommand(name: 'phil:secrets-rotation:compromise', description: 'Declares secrets compromised: another key signs at once')]
final class CompromiseCommand extends Command
{
    public function __construct(
        private readonly Rotator $rotator,
    ) {
        parent::__construct();
    }

    #[Override]
    protected function configure(): void
    {
        $this
            ->addArgument('secrets', InputArgument::IS_ARRAY, 'The compromised secrets')
            ->addOption('whole-ring', null, InputOption::VALUE_NONE, 'Every key of their rings is known, not only the current one')
            ->addOption('all', null, InputOption::VALUE_NONE, 'Every initialized secret of the inventory, its whole ring')
            ->addOption('force', null, InputOption::VALUE_NONE, 'Without asking');
    }

    #[Override]
    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        /** @var list<string> $secrets */
        $secrets = $input->getArgument('secrets');
        $all = true === $input->getOption('all');

        if ($all === ([] !== $secrets)) {
            $io->error('Name the compromised secrets, or give --all.');

            return Command::INVALID;
        }

        $what = $all ? 'every secret of the inventory' : implode(', ', $secrets);

        if (true !== $input->getOption('force') && !$io->confirm(\sprintf('Compromise %s? What their keys signed is refused at once.', $what), false)) {
            $io->writeln('Nothing was compromised.');

            return Command::FAILURE;
        }

        try {
            $rings = $all ? $this->rotator->compromiseAll() : $this->compromise($secrets, true === $input->getOption('whole-ring'));
        } catch (SecretsRotationExceptionInterface $secretsRotationException) {
            $io->error($secretsRotationException->getMessage());

            return Command::FAILURE;
        }

        foreach ($rings as $secret => $ring) {
            $io->writeln(\sprintf('%s: version %d signs; %d keys compromised', $secret, $ring->current()->version, \count($ring->compromised())));
        }

        return Command::SUCCESS;
    }

    /**
     * @param list<string> $secrets
     *
     * @return array<string, KeyRing>
     */
    private function compromise(array $secrets, bool $wholeRing): array
    {
        $rings = [];

        foreach ($secrets as $secret) {
            $rings[$secret] = $this->rotator->compromise($secret, $wholeRing);
        }

        return $rings;
    }
}
