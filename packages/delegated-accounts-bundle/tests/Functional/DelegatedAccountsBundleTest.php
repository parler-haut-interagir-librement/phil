<?php

declare(strict_types=1);

namespace Phil\DelegatedAccountsBundle\Tests\Functional;

use DateTimeImmutable;
use Doctrine\DBAL\Connection;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Tools\SchemaTool;
use Override;
use Phil\DelegatedAccounts\DelegatedAccounts;
use Phil\DelegatedAccounts\Delegation;
use Phil\DelegatedAccounts\DelegationKind;
use Phil\DelegatedAccountsBundle\Tests\Fixtures\RecordingSwitchListener;
use Phil\DelegatedAccountsBundle\Tests\Functional\App\TestKernel;
use Phil\IdentityProviderBundle\Application\Contract\Delegations;
use PHPUnit\Framework\Attributes\CoversNothing;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\Console\Tester\CommandTester;

#[CoversNothing]
final class DelegatedAccountsBundleTest extends KernelTestCase
{
    #[Override]
    protected static function getKernelClass(): string
    {
        return TestKernel::class;
    }

    #[Override]
    protected function setUp(): void
    {
        self::bootKernel();
        $entityManager = self::getContainer()->get('doctrine.orm.entity_manager');
        self::assertInstanceOf(EntityManagerInterface::class, $entityManager);
        $connection = $entityManager->getConnection();

        // The tables come from the schema the ORM generates, as `doctrine:migrations:diff` would write them.
        $schema = new SchemaTool($entityManager)->getSchemaFromMetadata([]);
        self::assertTrue($schema->hasTable('phil_delegation'));
        self::assertTrue($schema->hasTable('phil_delegation_session'));

        foreach (['phil_delegation', 'phil_delegation_session'] as $table) {
            $connection->executeStatement('DROP TABLE IF EXISTS '.$table);
        }

        foreach ($schema->toSql($connection->getDatabasePlatform()) as $sql) {
            $connection->executeStatement($sql);
        }
    }

    public function testAParentActsForTheirChildAndTheIdentityProviderNamesThemAsActor(): void
    {
        $accounts = self::getContainer()->get(DelegatedAccounts::class);
        self::assertInstanceOf(DelegatedAccounts::class, $accounts);
        $now = new DateTimeImmutable('2026-12-22 09:00:00');

        $accounts->grant(
            Delegation::until('d-1', DelegationKind::Guardian, 'parent', 'child', ['identity.sign-in', 'profile.edit'], $now, null, 'parent', $now),
            ['identity.sign-in', 'profile.edit'],
            allowWithheldRights: true,
        );
        $accounts->switchTo('session-1', 'parent', 'child', $now);

        $port = self::getContainer()->get('test.delegations');
        self::assertInstanceOf(Delegations::class, $port);
        self::assertSame(['child'], $port->actingFor('parent', 'session-1'));
        self::assertTrue($port->allows('parent', 'child', $now));

        $accounts->revoke('d-1', 'parent', $now->modify('+1 hour'));

        self::assertFalse($port->allows('parent', 'child', $now->modify('+1 hour')));
        self::assertSame('parent', $accounts->actingAs('session-1', 'parent', $now->modify('+1 hour')));
        self::assertSame([], $port->actingFor('parent', 'session-1'));

        $listener = self::getContainer()->get(RecordingSwitchListener::class);
        self::assertInstanceOf(RecordingSwitchListener::class, $listener);
        self::assertSame([['session-1', 'parent', 'child'], ['session-1', 'child', 'parent']], $listener->switches);

        $connection = self::getContainer()->get('doctrine.dbal.default_connection');
        self::assertInstanceOf(Connection::class, $connection);
        self::assertEquals(1, $connection->fetchOne('SELECT COUNT(*) FROM phil_delegation WHERE revoked_at IS NOT NULL'));
    }

    public function testThePurgeForgetsTheChainsOlderThanTheLifetime(): void
    {
        $accounts = self::getContainer()->get(DelegatedAccounts::class);
        self::assertInstanceOf(DelegatedAccounts::class, $accounts);
        $now = new DateTimeImmutable('2026-12-22 09:00:00');
        $accounts->grant(Delegation::until('d-1', DelegationKind::Assistant, 'camille', 'front-desk', ['tickets.sell'], $now, null, 'manager', $now), ['tickets.sell']);
        $accounts->switchTo('session-1', 'camille', 'front-desk', $now);

        $clock = self::getContainer()->get('test.clock');
        self::assertInstanceOf(MockClock::class, $clock);
        $clock->modify('+31 days');

        $kernel = self::$kernel;
        self::assertNotNull($kernel);
        $tester = new CommandTester(new Application($kernel)->find('phil:delegated-accounts:purge-sessions'));
        $tester->execute([]);

        $tester->assertCommandIsSuccessful();
        self::assertStringContainsString('1 acting chain(s) forgotten.', $tester->getDisplay());
        self::assertSame([], $accounts->actingFor('camille', 'session-1'));
    }
}
