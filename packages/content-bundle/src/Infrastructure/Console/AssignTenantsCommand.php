<?php

declare(strict_types=1);

namespace Phil\ContentBundle\Infrastructure\Console;

use Override;
use Phil\ContentBundle\Infrastructure\Tenancy\AddressTenants;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 *     bin/console phil:content:tenancy:assign --dry-run.
 *
 * Run once, after the migration that adds `tenant_key` and before the new code serves requests: until then, the
 * addresses of the kinds that belong to tenants are found by nobody. Running it again changes nothing more.
 */
#[AsCommand(name: 'phil:content:tenancy:assign', description: 'Gives their tenant to the addresses written before the contents of each tenant were kept apart')]
final class AssignTenantsCommand extends Command
{
    public function __construct(
        private readonly AddressTenants $addresses,
    ) {
        parent::__construct();
    }

    #[Override]
    protected function configure(): void
    {
        $this->addOption('dry-run', null, InputOption::VALUE_NONE, 'Counts without writing');
    }

    #[Override]
    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $dryRun = true === $input->getOption('dry-run');
        $result = $this->addresses->assign($dryRun);
        $missing = $this->addresses->withoutAddress();

        $io->writeln(\sprintf($dryRun ? '%d content(s) would be given their tenant.' : '%d content(s) given their tenant.', $result['assigned']));

        if ([] !== $result['ownerless']) {
            $io->section('Without a tenant, or deleted: nobody is served their addresses');
            $io->listing($result['ownerless']);
        }

        if ([] !== $result['refused']) {
            $io->section('Already holding the same address in their tenant: the former one is left unused');
            $io->listing($result['refused']);
        }

        if ([] !== $missing) {
            $io->section('Published without an address, which another tenant took: save and publish them again');
            $io->table(['Content', 'Locale'], $missing);
        }

        return Command::SUCCESS;
    }
}
