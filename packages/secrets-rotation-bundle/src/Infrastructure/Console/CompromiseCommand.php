<?php

declare(strict_types=1);

namespace Phil\SecretsRotationBundle\Infrastructure\Console;

use Override;
use Phil\SecretsRotation\Exception\StaleKeyRing;
use Phil\SecretsRotation\Inventory;
use Phil\SecretsRotation\RetirementKind;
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
 * the command asks first, unless --force. Each secret is compromised on its own: one that fails stops none of the others,
 * and the command says which still serve their leaked keys and how to run it again for those alone.
 */
#[AsCommand(name: 'phil:secrets-rotation:compromise', description: 'Declares secrets compromised: another key signs at once')]
final class CompromiseCommand extends Command
{
    public function __construct(
        private readonly Rotator $rotator,
        private readonly Inventory $inventory,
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

        $wholeRing = $all || true === $input->getOption('whole-ring');
        $compromises = $all ? $this->rotator->compromiseInventory() : $this->rotator->compromiseEach($secrets, $wholeRing);
        $failed = [];
        $status = Command::SUCCESS;

        foreach ($compromises as $compromise) {
            if (null === $compromise->ring) {
                $failed[] = $compromise->secret;
                // The leaked key may be a previous one now: without --whole-ring, only its replacement would be compromised.
                $wholeRing = $wholeRing || $compromise->failure instanceof StaleKeyRing;
                $io->writeln(\sprintf('<error>%s: NOT compromised, its keys still serve: %s</error>', $compromise->secret, $compromise->reason()));

                continue;
            }

            $io->writeln(\sprintf('%s: version %d signs; %d keys compromised', $compromise->secret, $compromise->ring->current()->version, \count($compromise->ring->compromised())));

            if (null !== $compromise->failure) {
                $status = Command::FAILURE;
                $io->writeln(\sprintf('<comment>%s: compromised, but a listener failed: %s</comment>', $compromise->secret, $compromise->reason()));
            }

            match ($this->inventory->get($compromise->secret)->retirement->kind) {
                RetirementKind::AfterRewrap => $io->writeln(\sprintf('%s: encrypt again what the compromised keys encrypted', $compromise->secret)),
                RetirementKind::Forever => $io->writeln(\sprintf('%s: keep searching under the compromised keys, with KeyRings::readingMaterials()', $compromise->secret)),
                default => null,
            };
        }

        if ([] === $failed) {
            return $status;
        }

        $io->error(\sprintf('%d of %d secrets still serve their leaked keys. Once the cause is fixed, run: bin/console phil:secrets-rotation:compromise %s%s', \count($failed), \count($compromises), implode(' ', $failed), $wholeRing ? ' --whole-ring' : ''));

        return Command::FAILURE;
    }
}
