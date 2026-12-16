<?php

declare(strict_types=1);

namespace Phil\TenancyBundle\Infrastructure\Console;

use Doctrine\DBAL\Platforms\PostgreSQLPlatform;
use Doctrine\ORM\EntityManagerInterface;
use Override;
use Phil\TenancyBundle\Infrastructure\Doctrine\RowLevelSecurity\RowLevelSecurityConfig;
use Phil\TenancyBundle\Infrastructure\Doctrine\RowLevelSecurity\RowLevelSecurityPolicies;
use Phil\TenancyBundle\Infrastructure\Doctrine\RowLevelSecurity\TenantTable;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

/**
 *     bin/console phil:tenancy:rls:check.
 *
 * Checks, on the database itself, that the second barrier holds: the connection is PostgreSQL; its role is neither a
 * superuser nor allowed to bypass row-level security, which would turn every policy off; and every tenant-scoped
 * table has its security enabled and forced, under the bundle's policy with its exact predicate, and under no other
 * permissive policy that applies to the role. Each problem is printed; the command fails while there is one, so that
 * a deployment can stop on it.
 */
#[AsCommand(name: 'phil:tenancy:rls:check', description: 'Checks that every tenant-scoped table is held by its row-level security policy')]
final class RowLevelSecurityCheckCommand extends Command
{
    private const string POLICIES = <<<'SQL'
        SELECT p.polname AS name, p.polpermissive AS permissive, p.polcmd::text AS command,
               pg_get_expr(p.polqual, p.polrelid) AS qual, pg_get_expr(p.polwithcheck, p.polrelid) AS with_check,
               (0::oid = ANY (p.polroles) OR EXISTS (SELECT 1 FROM unnest(p.polroles) AS r(oid) WHERE pg_has_role(current_user, r.oid, 'MEMBER'))) AS applies
          FROM pg_policy p
         WHERE p.polrelid = to_regclass(?)
         ORDER BY p.polname
        SQL;

    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly RowLevelSecurityPolicies $policies,
        private readonly RowLevelSecurityConfig $config,
    ) {
        parent::__construct();
    }

    #[Override]
    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $problems = $this->problems();

        foreach ($problems as $problem) {
            $output->writeln('<error>✗</error> '.$problem);
        }

        if ([] !== $problems) {
            return Command::FAILURE;
        }

        $output->writeln(\sprintf('<info>✓</info> %d tenant-scoped tables are held by the policy %s.', \count($this->policies->tables($this->entityManager)), $this->config->policy));

        return Command::SUCCESS;
    }

    /**
     * @return list<string>
     */
    private function problems(): array
    {
        $connection = $this->entityManager->getConnection();

        if (!$connection->getDatabasePlatform() instanceof PostgreSQLPlatform) {
            return ['Row-level security needs PostgreSQL; this connection is not.'];
        }

        $problems = [];
        $role = $connection->fetchAssociative('SELECT current_user AS name, rolsuper, rolbypassrls FROM pg_roles WHERE rolname = current_user');
        $roleName = false === $role ? 'current_user' : $this->text($role['name']);

        if (false !== $role && (true === $role['rolsuper'] || true === $role['rolbypassrls'])) {
            $problems[] = \sprintf('The role %s bypasses row-level security: connect with a role that is neither a superuser nor BYPASSRLS.', $roleName);
        }

        foreach ($this->policies->tables($this->entityManager) as $table) {
            $state = $connection->fetchAssociative('SELECT relrowsecurity, relforcerowsecurity FROM pg_class WHERE oid = to_regclass(?)', [$table->table]);

            if (false === $state) {
                $problems[] = \sprintf('The table %s does not exist.', $table->table);

                continue;
            }

            if (true !== $state['relrowsecurity']) {
                $problems[] = \sprintf('The table %s does not have row-level security enabled.', $table->table);
            }

            if (true !== $state['relforcerowsecurity']) {
                $problems[] = \sprintf('The table %s does not force row-level security on its owner.', $table->table);
            }

            array_push($problems, ...$this->policyProblems($connection->fetchAllAssociative(self::POLICIES, [$table->table]), $table, $roleName));
        }

        return $problems;
    }

    /**
     * Every policy of the table that applies to the role of the connection is weighed, not only the bundle's:
     * PostgreSQL ORs the permissive policies of a command together, so one more, whatever it reads, can open the rows
     * of every tenant. A restrictive policy only narrows them and is left alone.
     *
     * @param list<array<string, mixed>> $policies
     *
     * @return list<string>
     */
    private function policyProblems(array $policies, TenantTable $table, string $role): array
    {
        $problems = [];
        $held = false;

        foreach ($policies as $policy) {
            $name = $this->text($policy['name']);

            if ($name === $this->config->policy) {
                $held = true === $policy['permissive'] && '*' === $policy['command'] && true === $policy['applies']
                    && $this->isTenantPredicate($this->text($policy['qual']), $table) && $this->isTenantPredicate($this->text($policy['with_check']), $table);

                continue;
            }

            if (true === $policy['permissive'] && true === $policy['applies']) {
                $problems[] = \sprintf('The table %s has another permissive policy, %s, that applies to the role %s: permissive policies add up, so it can open the rows of other tenants.', $table->table, $name, $role);
            }
        }

        if (!$held) {
            array_unshift($problems, \sprintf('The table %s has no permissive policy %s, for every command and applying to the role %s, whose USING and WITH CHECK are both %s.', $table->table, $this->config->policy, $role, $this->policies->predicate($table)));
        }

        return $problems;
    }

    /**
     * Compares the predicate as PostgreSQL prints it back: the cast to `text` disappears on a column that is already
     * `text`, so both forms are the bundle's predicate, and nothing else, not even an `OR` around it, is.
     */
    private function isTenantPredicate(string $expression, TenantTable $table): bool
    {
        $setting = \sprintf("current_setting('%s'::text, true)", $this->config->setting);

        return \in_array($expression, [\sprintf('((%s)::text = %s)', $table->column, $setting), \sprintf('(%s = %s)', $table->column, $setting)], true);
    }

    private function text(mixed $value): string
    {
        return \is_string($value) ? $value : '';
    }
}
