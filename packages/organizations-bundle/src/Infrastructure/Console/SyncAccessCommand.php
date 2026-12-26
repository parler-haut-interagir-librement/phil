<?php

declare(strict_types=1);

namespace Phil\OrganizationsBundle\Infrastructure\Console;

use Override;
use Phil\OrganizationsBundle\Application\Contract\OrganizationStore;
use Phil\OrganizationsBundle\Application\Exception\UnknownOrganization;
use Phil\OrganizationsBundle\Application\Organizations;
use Phil\OrganizationsBundle\Domain\Model\Organization;
use Phil\OrganizationsBundle\Infrastructure\Access\AccessSync;
use Phil\ResourcePermissions\Contract\TupleScope;
use Phil\ResourcePermissions\Exception\UnscopedTuples;
use Phil\ResourcePermissions\Partition;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

/**
 *     bin/console phil:organizations:sync-access acme-guild
 *     bin/console phil:organizations:sync-access --all.
 *
 * Brings the access model of `phil/access-bundle` back to the memberships: the rights that are missing are given, those
 * left after a departure are taken away. When the tuples are partitioned by tenant, it writes to the command's tenant,
 * and `--all` is refused: the organizations do not say which tenant they are of.
 */
#[AsCommand(name: 'phil:organizations:sync-access', description: 'Gives the access rights the memberships say, and takes the others away')]
final class SyncAccessCommand extends Command
{
    public function __construct(
        private readonly Organizations $organizations,
        private readonly AccessSync $sync,
        private readonly TupleScope $scope,
    ) {
        parent::__construct();
    }

    #[Override]
    protected function configure(): void
    {
        $this->addArgument('organizations', InputArgument::IS_ARRAY, 'Their identifiers or slugs');
        $this->addOption('all', null, InputOption::VALUE_NONE, 'Every organization, when the tuples are not partitioned by tenant');
    }

    #[Override]
    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        /** @var list<string> $names */
        $names = $input->getArgument('organizations');
        $all = true === $input->getOption('all');

        if ($all === ([] !== $names)) {
            $output->writeln('Give the organizations, or --all.');

            return Command::INVALID;
        }

        try {
            if ($all && Partition::DEFAULT !== $this->scope->partition()) {
                $output->writeln('The tuples are partitioned by tenant: give the organizations of this tenant rather than --all.');

                return Command::INVALID;
            }

            foreach ($all ? $this->every() : array_map($this->organizations->find(...), $names) as $organization) {
                [$written, $deleted] = $this->sync->sync($organization->id);
                $output->writeln(\sprintf('%s: %d written, %d deleted', $organization->slug->value, $written, $deleted));
            }
        } catch (UnknownOrganization|UnscopedTuples $exception) {
            $output->writeln($exception->getMessage());

            return Command::FAILURE;
        }

        return Command::SUCCESS;
    }

    /**
     * @return iterable<Organization>
     */
    private function every(): iterable
    {
        $after = null;

        do {
            $page = $this->organizations->list(null, OrganizationStore::MAX_PAGE, $after);
            yield from $page;
            $after = array_last($page)?->slug->value;
        } while (null !== $after);
    }
}
