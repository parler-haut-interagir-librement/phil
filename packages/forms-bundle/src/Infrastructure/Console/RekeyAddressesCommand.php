<?php

declare(strict_types=1);

namespace Phil\FormsBundle\Infrastructure\Console;

use Override;
use Phil\FormsBundle\Application\AddressRekeying;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

/**
 *     bin/console phil:forms:rekey-addresses [--write].
 *
 * Run once `digest_key` is replaced and the old key listed in `previous_digest_keys`: when it succeeds with `--write`,
 * the old key can leave the configuration. It fails while an entry is left that only another key explains.
 */
#[AsCommand(name: 'phil:forms:rekey-addresses', description: 'Recomputes the digests of the addresses kept under the previous keys')]
final class RekeyAddressesCommand extends Command
{
    public function __construct(
        private readonly AddressRekeying $rekeying,
    ) {
        parent::__construct();
    }

    #[Override]
    protected function configure(): void
    {
        $this->addOption('write', null, InputOption::VALUE_NONE, 'Save the digests recomputed');
    }

    #[Override]
    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $write = true === $input->getOption('write');
        $counts = $this->rekeying->rekey($write);

        $output->writeln(\sprintf(
            '%d address(es) under the current key, %d %s, %d left under another key.',
            $counts['current'],
            $counts['recomputed'],
            $write ? 'recomputed' : 'to recompute with --write',
            $counts['left'],
        ));

        if (0 === $counts['left']) {
            return Command::SUCCESS;
        }

        $output->writeln('Keep the previous keys until the entries left are deleted, or add the key they were kept under.');

        return Command::FAILURE;
    }
}
