<?php

declare(strict_types=1);

namespace Phil\TenancyBundle\Tests\Unit\Infrastructure\Console;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Platforms\AbstractPlatform;
use Doctrine\DBAL\Platforms\PostgreSQLPlatform;
use Doctrine\DBAL\Platforms\SQLitePlatform;
use Doctrine\ORM\Configuration;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Mapping\ClassMetadata;
use Doctrine\ORM\Mapping\ClassMetadataFactory;
use Phil\TenancyBundle\Infrastructure\Console\RowLevelSecurityCheckCommand;
use Phil\TenancyBundle\Infrastructure\Console\RowLevelSecurityPoliciesCommand;
use Phil\TenancyBundle\Infrastructure\Doctrine\RowLevelSecurity\RowLevelSecurityConfig;
use Phil\TenancyBundle\Infrastructure\Doctrine\RowLevelSecurity\RowLevelSecurityPolicies;
use Phil\TenancyBundle\Tests\Unit\Infrastructure\Doctrine\Fixture\NotScoped;
use Phil\TenancyBundle\Tests\Unit\Infrastructure\Doctrine\Fixture\ScopedByAssociation;
use Phil\TenancyBundle\Tests\Unit\Infrastructure\Doctrine\Fixture\ScopedByField;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;

/**
 * The commands without a database: the statements they print, and the refusal of a connection that is not
 * PostgreSQL. Their checks on a real server are in the PostgreSQL integration test.
 */
#[CoversClass(RowLevelSecurityPoliciesCommand::class)]
#[CoversClass(RowLevelSecurityCheckCommand::class)]
final class RowLevelSecurityCommandsTest extends TestCase
{
    private const array APP = ['name' => 'app', 'rolsuper' => false, 'rolbypassrls' => false];

    public function testThePoliciesArePrintedOneStatementPerLine(): void
    {
        $tester = new CommandTester(new RowLevelSecurityPoliciesCommand($this->entityManager(true), new RowLevelSecurityPolicies(new RowLevelSecurityConfig())));

        self::assertSame(Command::SUCCESS, $tester->execute([]));
        self::assertSame(<<<'SQL'
            ALTER TABLE invoice ENABLE ROW LEVEL SECURITY;
            ALTER TABLE invoice FORCE ROW LEVEL SECURITY;
            DROP POLICY IF EXISTS phil_tenant_isolation ON invoice;
            CREATE POLICY phil_tenant_isolation ON invoice USING (tenant_ref::text = current_setting('phil.tenant_id', true)) WITH CHECK (tenant_ref::text = current_setting('phil.tenant_id', true));

            SQL, $tester->getDisplay());
    }

    public function testTheirRemovalIsPrintedForTheDownOfAMigration(): void
    {
        $tester = new CommandTester(new RowLevelSecurityPoliciesCommand($this->entityManager(true), new RowLevelSecurityPolicies(new RowLevelSecurityConfig())));

        $tester->execute(['--disable' => true]);

        self::assertSame("DROP POLICY IF EXISTS phil_tenant_isolation ON invoice;\nALTER TABLE invoice NO FORCE ROW LEVEL SECURITY;\nALTER TABLE invoice DISABLE ROW LEVEL SECURITY;\n", $tester->getDisplay());
    }

    public function testWithoutATenantScopedEntityNothingIsPrinted(): void
    {
        $tester = new CommandTester(new RowLevelSecurityPoliciesCommand($this->entityManager(false), new RowLevelSecurityPolicies(new RowLevelSecurityConfig())));

        self::assertSame(Command::SUCCESS, $tester->execute([]));
        self::assertSame("-- No entity is tenant-scoped.\n", $tester->getDisplay());
    }

    public function testTheCheckRefusesAConnectionThatIsNotPostgreSql(): void
    {
        $config = new RowLevelSecurityConfig();
        $tester = new CommandTester(new RowLevelSecurityCheckCommand($this->entityManager(true, new SQLitePlatform()), new RowLevelSecurityPolicies($config), $config));

        self::assertSame(Command::FAILURE, $tester->execute([]));
        self::assertStringContainsString('Row-level security needs PostgreSQL; this connection is not.', $tester->getDisplay());
    }

    public function testTheCheckPassesWhenEveryTableIsHeld(): void
    {
        $tester = $this->check(self::APP, ['invoice' => $this->held('tenant_ref'), 'line' => $this->held('tenant_id')]);

        self::assertSame(Command::SUCCESS, $tester->getStatusCode());
        self::assertSame("✓ 2 tenant-scoped tables are held by the policy phil_tenant_isolation.\n", $tester->getDisplay());
    }

    public function testARoleTheCatalogueDoesNotListIsNoProblem(): void
    {
        self::assertSame(Command::SUCCESS, $this->check(false, ['invoice' => $this->held('tenant_ref'), 'line' => $this->held('tenant_id')])->getStatusCode());
    }

    #[TestWith([true, false])]
    #[TestWith([false, true])]
    public function testARoleThatBypassesTheSecurityFailsTheCheck(bool $superuser, bool $bypass): void
    {
        $tester = $this->check(['name' => 'owner', 'rolsuper' => $superuser, 'rolbypassrls' => $bypass], ['invoice' => $this->held('tenant_ref'), 'line' => $this->held('tenant_id')]);

        self::assertSame(Command::FAILURE, $tester->getStatusCode());
        self::assertSame("✗ The role owner bypasses row-level security: connect with a role that is neither a superuser nor BYPASSRLS.\n", $tester->getDisplay());
    }

    public function testEveryProblemOfEveryTableIsPrinted(): void
    {
        $tester = $this->check(['name' => 'app', 'rolsuper' => false, 'rolbypassrls' => false], ['line' => ['relrowsecurity' => false, 'relforcerowsecurity' => false, 'policies' => []]]);

        self::assertSame(Command::FAILURE, $tester->getStatusCode());
        self::assertSame(<<<'TXT'
            ✗ The table invoice does not exist.
            ✗ The table line does not have row-level security enabled.
            ✗ The table line does not force row-level security on its owner.
            ✗ The table line has no permissive policy phil_tenant_isolation, for every command and applying to the role app, whose USING and WITH CHECK are both tenant_id::text = current_setting('phil.tenant_id', true).

            TXT, $tester->getDisplay());
    }

    #[TestWith(['qual', 'true'])]
    #[TestWith(['with_check', 'true'])]
    #[TestWith(['qual', null])]
    #[TestWith(['qual', "(((tenant_id)::text = current_setting('phil.tenant_id'::text, true)) OR true)"])]
    #[TestWith(['with_check', "(((tenant_id)::text = current_setting('phil.tenant_id'::text, true)) OR (current_setting('phil.tenant_id'::text, true) IS NOT NULL))"])]
    #[TestWith(['qual', "((tenant_ref)::text = current_setting('phil.tenant_id'::text, true))"])]
    #[TestWith(['qual', "((tenant_id)::text = current_setting('phil.other'::text, true))"])]
    #[TestWith(['qual', "((tenant_id)::text <> current_setting('phil.tenant_id'::text, true))"])]
    #[TestWith(['permissive', false])]
    #[TestWith(['command', 'r'])]
    #[TestWith(['applies', false])]
    public function testThePolicyMustHoldEveryRowToTheActiveTenant(string $field, mixed $value): void
    {
        $tester = $this->check(self::APP, ['invoice' => $this->held('tenant_ref'), 'line' => $this->held('tenant_id', [[$field => $value] + $this->policy('tenant_id')])]);

        self::assertSame(Command::FAILURE, $tester->getStatusCode());
        self::assertSame("✗ The table line has no permissive policy phil_tenant_isolation, for every command and applying to the role app, whose USING and WITH CHECK are both tenant_id::text = current_setting('phil.tenant_id', true).\n", $tester->getDisplay());
    }

    public function testAColumnAlreadyOfTypeTextIsComparedWithoutItsCast(): void
    {
        $predicate = "(tenant_id = current_setting('phil.tenant_id'::text, true))";

        $tester = $this->check(self::APP, ['invoice' => $this->held('tenant_ref'), 'line' => $this->held('tenant_id', [['qual' => $predicate, 'with_check' => $predicate] + $this->policy('tenant_id')])]);

        self::assertSame(Command::SUCCESS, $tester->getStatusCode());
    }

    /**
     * The catalogue lists the policies by name: the bundle's comes before `reports_open`, and the policies after it
     * are weighed too.
     */
    public function testAnotherPermissivePolicyOfTheRoleFailsTheCheck(): void
    {
        $open = ['name' => 'reports_open', 'permissive' => true, 'command' => 'r', 'qual' => 'true', 'with_check' => null, 'applies' => true];

        $tester = $this->check(self::APP, ['invoice' => $this->held('tenant_ref'), 'line' => $this->held('tenant_id', [$this->policy('tenant_id'), $open])]);

        self::assertSame(Command::FAILURE, $tester->getStatusCode());
        self::assertSame("✗ The table line has another permissive policy, reports_open, that applies to the role app: permissive policies add up, so it can open the rows of other tenants.\n", $tester->getDisplay());
    }

    public function testBothProblemsArePrintedWhenAnotherPolicyStandsInsteadOfTheBundles(): void
    {
        $open = ['name' => 'open', 'permissive' => true, 'command' => '*', 'qual' => 'true', 'with_check' => 'true', 'applies' => true];

        $tester = $this->check(false, ['invoice' => $this->held('tenant_ref'), 'line' => $this->held('tenant_id', [$open])]);

        self::assertSame(<<<'TXT'
            ✗ The table line has no permissive policy phil_tenant_isolation, for every command and applying to the role current_user, whose USING and WITH CHECK are both tenant_id::text = current_setting('phil.tenant_id', true).
            ✗ The table line has another permissive policy, open, that applies to the role current_user: permissive policies add up, so it can open the rows of other tenants.

            TXT, $tester->getDisplay());
    }

    /**
     * A restrictive policy only narrows the rows, and a permissive one of another role does not reach the
     * application's.
     */
    #[TestWith([false, true])]
    #[TestWith([true, false])]
    public function testAPolicyThatCannotWidenTheRowsOfTheRoleIsLeftAlone(bool $permissive, bool $applies): void
    {
        $other = ['name' => 'audit', 'permissive' => $permissive, 'command' => '*', 'qual' => 'true', 'with_check' => 'true', 'applies' => $applies];

        $tester = $this->check(self::APP, ['invoice' => $this->held('tenant_ref'), 'line' => $this->held('tenant_id', [$other, $this->policy('tenant_id')])]);

        self::assertSame(Command::SUCCESS, $tester->getStatusCode());
    }

    /**
     * @param list<array<string, mixed>>|null $policies
     *
     * @return array{relrowsecurity: bool, relforcerowsecurity: bool, policies: list<array<string, mixed>>}
     */
    private function held(string $column = 'tenant_ref', ?array $policies = null): array
    {
        return ['relrowsecurity' => true, 'relforcerowsecurity' => true, 'policies' => $policies ?? [$this->policy($column)]];
    }

    /**
     * The bundle's policy as `pg_policy` answers it: PostgreSQL prints the predicate back with its casts.
     *
     * @return array<string, mixed>
     */
    private function policy(string $column): array
    {
        $check = \sprintf("((%s)::text = current_setting('phil.tenant_id'::text, true))", $column);

        return ['name' => 'phil_tenant_isolation', 'permissive' => true, 'command' => '*', 'qual' => $check, 'with_check' => $check, 'applies' => true];
    }

    /**
     * Runs the check on a PostgreSQL connection whose catalogue answers `$role` and, for each table, its state and its
     * policies, or nothing when the table is missing.
     *
     * @param array<string, mixed>|false          $role
     * @param array<string, array<string, mixed>> $states
     */
    private function check(array|false $role, array $states): CommandTester
    {
        $invoice = new ClassMetadata(ScopedByField::class);
        $invoice->setPrimaryTable(['name' => 'invoice']);
        $invoice->mapField(['fieldName' => 'tenantRef', 'columnName' => 'tenant_ref', 'type' => 'string']);

        $line = new ClassMetadata(ScopedByAssociation::class);
        $line->setPrimaryTable(['name' => 'line']);
        $line->mapManyToOne(['fieldName' => 'tenant', 'targetEntity' => NotScoped::class, 'joinColumns' => [['name' => 'tenant_id', 'referencedColumnName' => 'id']]]);

        $factory = self::createStub(ClassMetadataFactory::class);
        $factory->method('getAllMetadata')->willReturn([$line, $invoice]);

        $connection = self::createStub(Connection::class);
        $connection->method('getDatabasePlatform')->willReturn(new PostgreSQLPlatform());
        $connection->method('fetchAssociative')->willReturnCallback(static function (string $sql, array $params = []) use ($role, $states): array|false {
            if (str_contains($sql, 'pg_roles')) {
                return $role;
            }

            self::assertStringContainsString('pg_class', $sql);
            self::assertIsString($params[0] ?? null);
            $state = $states[$params[0]] ?? null;

            return null === $state ? false : array_diff_key($state, ['policies' => true]);
        });
        $connection->method('fetchAllAssociative')->willReturnCallback(static function (string $sql, array $params = []) use ($states): array {
            self::assertStringContainsString('pg_policy', $sql);
            self::assertStringContainsString('pg_has_role(current_user', $sql, 'The policies are weighed for the role of the connection.');
            self::assertIsString($params[0] ?? null);
            self::assertArrayHasKey($params[0], $states, 'The policies of a missing table are not read.');

            $policies = $states[$params[0]]['policies'] ?? null;
            self::assertIsList($policies);

            return $policies;
        });

        $entityManager = self::createStub(EntityManagerInterface::class);
        $entityManager->method('getMetadataFactory')->willReturn($factory);
        $entityManager->method('getConnection')->willReturn($connection);
        $entityManager->method('getConfiguration')->willReturn(new Configuration());

        $config = new RowLevelSecurityConfig();
        $tester = new CommandTester(new RowLevelSecurityCheckCommand($entityManager, new RowLevelSecurityPolicies($config), $config));
        $tester->execute([]);

        return $tester;
    }

    private function entityManager(bool $scoped, ?AbstractPlatform $platform = null): EntityManagerInterface
    {
        $invoice = new ClassMetadata(ScopedByField::class);
        $invoice->setPrimaryTable(['name' => 'invoice']);
        $invoice->mapField(['fieldName' => 'tenantRef', 'columnName' => 'tenant_ref', 'type' => 'string']);

        $other = new ClassMetadata(NotScoped::class);
        $other->setPrimaryTable(['name' => 'currency']);

        $factory = self::createStub(ClassMetadataFactory::class);
        $factory->method('getAllMetadata')->willReturn($scoped ? [$invoice, $other] : [$other]);

        $connection = self::createStub(Connection::class);
        $connection->method('getDatabasePlatform')->willReturn($platform ?? new PostgreSQLPlatform());

        $entityManager = self::createStub(EntityManagerInterface::class);
        $entityManager->method('getMetadataFactory')->willReturn($factory);
        $entityManager->method('getConnection')->willReturn($connection);
        $entityManager->method('getConfiguration')->willReturn(new Configuration());

        return $entityManager;
    }
}
