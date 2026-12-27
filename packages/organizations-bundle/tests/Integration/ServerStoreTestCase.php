<?php

declare(strict_types=1);

namespace Phil\OrganizationsBundle\Tests\Integration;

use DateTimeImmutable;
use Doctrine\DBAL\Configuration;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\DriverManager;
use Doctrine\DBAL\Tools\DsnParser;
use LogicException;
use Override;
use Phil\OrganizationsBundle\Application\Contract\OrganizationStore;
use Phil\OrganizationsBundle\Application\Exception\InvitationNotUsable;
use Phil\OrganizationsBundle\Application\Exception\NotAMember;
use Phil\OrganizationsBundle\Application\Exception\OrganizationExists;
use Phil\OrganizationsBundle\Application\Exception\UnitArchived;
use Phil\OrganizationsBundle\Application\Exception\UnitCycle;
use Phil\OrganizationsBundle\Domain\Event\MemberLeft;
use Phil\OrganizationsBundle\Domain\Event\OrganizationLeftWithoutOwner;
use Phil\OrganizationsBundle\Domain\Model\Unit;
use Phil\OrganizationsBundle\Domain\ValueObject\InvitationId;
use Phil\OrganizationsBundle\Infrastructure\Dbal\DbalOrganizationStore;
use Phil\OrganizationsBundle\Infrastructure\Dbal\OrganizationTables;
use Phil\OrganizationsBundle\Tests\Fixtures\BeforeLock;
use Phil\OrganizationsBundle\Tests\Fixtures\Stage;
use Phil\OrganizationsBundle\Tests\Unit\Infrastructure\StoreTestCase;
use Symfony\Component\Process\Process;

/**
 * Every promise of a store on a real server read from the environment, the byte-for-byte comparison of its key columns,
 * and the writes of two connections: the last use of an invitation taken by one is not taken by the other, and an
 * organization locked by one waits for it.
 */
abstract class ServerStoreTestCase extends StoreTestCase
{
    private ?Connection $connection = null;

    private ?Connection $elsewhere = null;

    /**
     * The variable of the server's URL.
     */
    abstract protected function variable(): string;

    public function testTheLastUseTakenByOneConnectionIsNotTakenByAnother(): void
    {
        $store = $this->store();
        $store->addInvitation(self::invitation('i1', 'o1', 1, 1000, 5000), '$hash$1');

        $other = $this->connect();
        $other->beginTransaction();
        self::assertTrue(new DbalOrganizationStore($other)->useInvitation(InvitationId::fromString('i1'), new DateTimeImmutable('@2000')));
        $other->commit();
        $other->close();

        self::assertFalse($store->useInvitation(InvitationId::fromString('i1'), new DateTimeImmutable('@2000')));
        self::assertSame(1, $store->invitation(InvitationId::fromString('i1'))?->uses);
    }

    public function testKeyColumnsCompareByteForByte(): void
    {
        $store = $this->store();
        $store->saveOrganization(self::organization('o1', 'acme'));
        $store->saveMembership(self::membership('o1', 'ann', ['owner']));
        $store->saveMembership(self::membership('o1', 'ANN', ['member']));
        $store->addInvitation(self::invitation('i1', 'o1', 1, 1000, 5000), '$hash$abc');

        self::assertSame(['owner'], $store->membership(self::id('o1'), self::member('ann'))?->roles->names);
        self::assertSame(['member'], $store->membership(self::id('o1'), self::member('ANN'))?->roles->names);
        self::assertNull($store->membership(self::id('O1'), self::member('ann')));
        self::assertNull($store->invitationByHash(['$hash$ABC']));
        self::assertSame(1, $store->countWithRole(self::id('o1'), 'owner'));
        self::assertSame(0, $store->countWithRole(self::id('o1'), 'OWNER'));
    }

    public function testALockedOrganizationIsReadForUpdate(): void
    {
        $store = $this->store();
        $store->saveOrganization(self::organization('o1', 'acme'));

        self::assertSame('acme', $store->transactional(static fn (): ?string => $store->organization(self::id('o1'), true)?->slug->value));
    }

    public function testADatabaseOfTheFirstVersionGainsTheTablesOfTheUnits(): void
    {
        $this->store();
        $connection = $this->connection ?? throw new LogicException('No connection.');
        $tables = OrganizationTables::for($connection->getDatabasePlatform());

        foreach ($tables->downgrade() as $statement) {
            $connection->executeStatement($statement);
        }

        $manager = $connection->createSchemaManager();
        self::assertFalse($manager->introspectSchema()->hasTable(OrganizationTables::UNIT));
        $statements = $tables->upgrade($manager->introspectSchema(), $manager->createComparator());
        self::assertNotSame([], $statements);

        foreach ($statements as $statement) {
            self::assertStringNotContainsStringIgnoringCase('DROP', $statement);
            $connection->executeStatement($statement);
        }

        self::assertTrue($manager->introspectSchema()->hasTable(OrganizationTables::UNIT));
        self::assertTrue($manager->introspectSchema()->hasTable(OrganizationTables::UNIT_MEMBER));
        self::assertSame([], $tables->upgrade($manager->introspectSchema(), $manager->createComparator()));
    }

    public function testImportsAtTheSameInstantCreateOneUnitPerOrganization(): void
    {
        $stage = new Stage($this->store());
        $acme = $stage->organizations->create('Acme', Stage::member('ann'));
        $other = $stage->organizations->create('Other', Stage::member('ann'));
        $autoload = array_find(get_included_files(), static fn (string $file): bool => str_ends_with($file, '/vendor/autoload.php'));
        self::assertNotNull($autoload);
        $start = (string) (int) (hrtime(true) / 1000 + 1_500_000);
        $processes = [];

        foreach ([$acme, $other] as $organization) {
            for ($i = 0; $i < 6; ++$i) {
                $process = new Process([\PHP_BINARY, __DIR__.'/importer.php', $autoload, (string) getenv($this->variable()), $organization->id->value, 'Welcome', $start]);
                $process->start();
                $processes[] = [$organization, $process];
            }
        }

        $ids = [];

        foreach ($processes as [$organization, $process]) {
            self::assertSame(0, $process->wait(), $process->getErrorOutput());
            $ids[$organization->id->value][] = $process->getOutput();
        }

        foreach ([$acme, $other] as $organization) {
            self::assertSame(self::unitIds($stage->unitStore->units($organization->id)), array_values(array_unique($ids[$organization->id->value])));
        }

        self::assertNotSame($ids[$acme->id->value][0], $ids[$other->id->value][0]);
    }

    public function testAnImportInAnOlderTransactionSeesTheUnitCommittedSince(): void
    {
        $stage = new Stage($this->store());
        $acme = $stage->organizations->create('Acme', Stage::member('ann'));
        $elsewhere = $this->connect();
        $connection = $this->connection ?? throw new LogicException('No connection.');

        $connection->beginTransaction();
        self::assertSame([], $stage->unitStore->units($acme->id));
        $created = new Stage(new DbalOrganizationStore($elsewhere))->units->findOrCreate($acme->id, Stage::member('ann'), 'Welcome');
        $found = $stage->units->findOrCreate($acme->id, Stage::member('ann'), 'Welcome');
        $connection->commit();
        $elsewhere->close();

        self::assertSame($created->id->value, $found->id->value);
        self::assertSame(1, $stage->unitStore->countUnits($acme->id));
    }

    public function testAMoveSeesTheMoveCommittedWhileItWaited(): void
    {
        [$stage, $other, $lock] = $this->twoStages();
        $acme = $stage->acme();
        $north = $stage->units->create($acme->id, Stage::member('ann'), 'North');
        $south = $stage->units->create($acme->id, Stage::member('ann'), 'South');
        $lock->then = static fn (): Unit => $other->units->move($north->id, Stage::member('ann'), $south->id);

        try {
            $stage->units->move($south->id, Stage::member('ann'), $north->id);
            self::fail('Two moves made a cycle.');
        } catch (UnitCycle) {
        }

        self::assertSame(
            [$south->id->value, $north->id->value],
            array_map(static fn (Unit $unit): string => $unit->id->value, $stage->unitStore->units($acme->id)),
        );
    }

    public function testAMemberRemovedMeanwhileDoesNotComeBackByAnOldInvitation(): void
    {
        [$stage, $other, $lock] = $this->twoStages();
        $acme = $stage->acme();
        $token = $stage->invitations->create($acme->id, Stage::member('ann'), ['member'])->token;
        $lock->then = static fn () => $other->members->remove($acme->id, Stage::member('ann'), Stage::member('cam'));

        try {
            $stage->invitations->accept($token, Stage::member('cam'));
            self::fail('A member removed came back by an old invitation.');
        } catch (InvitationNotUsable $invitationNotUsable) {
            self::assertSame(InvitationNotUsable::REMOVED, $invitationNotUsable->reason);
        }

        self::assertNull($stage->store->membership($acme->id, Stage::member('cam')));
    }

    public function testAMemberRemovedMeanwhileJoinsNoTeam(): void
    {
        [$stage, $other, $lock] = $this->twoStages();
        $acme = $stage->acme();
        $team = $stage->teams->create($acme->id, Stage::member('ann'), 'Design');
        $lock->then = static fn () => $other->members->remove($acme->id, Stage::member('ann'), Stage::member('cam'));

        try {
            $stage->teams->addMember($team->id, Stage::member('ann'), Stage::member('cam'), ['member']);
            self::fail('A former member joined a team.');
        } catch (NotAMember) {
        }

        self::assertSame([], $stage->store->teamMemberships($team->id));
    }

    public function testAMemberRemovedMeanwhileJoinsNoUnit(): void
    {
        [$stage, $other, $lock] = $this->twoStages();
        $acme = $stage->acme();
        $sales = $stage->units->create($acme->id, Stage::member('ann'), 'Sales');
        $lock->then = static fn () => $other->members->remove($acme->id, Stage::member('ann'), Stage::member('cam'));

        try {
            $stage->units->addMember($sales->id, Stage::member('ann'), Stage::member('cam'), ['member']);
            self::fail('A former member joined a unit.');
        } catch (NotAMember) {
        }

        self::assertSame([], $stage->unitStore->unitMemberships($sales->id, 10));
    }

    public function testAUnitArchivedMeanwhileIsNotRenamed(): void
    {
        [$stage, $other, $lock] = $this->twoStages();
        $sales = $stage->units->create($stage->acme()->id, Stage::member('ann'), 'Sales');
        $lock->then = static fn (): Unit => $other->units->archive($sales->id, Stage::member('ann'));

        try {
            $stage->units->rename($sales->id, Stage::member('ann'), 'Selling');
            self::fail('An archived unit was renamed.');
        } catch (UnitArchived) {
        }

        self::assertFalse($stage->units->get($sales->id)->isActive());
    }

    public function testAnErasureAnnouncesTheOrganizationTheOtherOwnerJustLeft(): void
    {
        [$stage, $other, $lock] = $this->twoStages();
        $acme = $stage->acme();
        $stage->members->changeRoles($acme->id, Stage::member('ann'), Stage::member('bob'), ['owner']);
        $lock->then = static fn () => $other->erasure->erase(Stage::member('bob'));
        $stage->events->clear();

        $stage->erasure->erase(Stage::member('ann'));

        self::assertSame([MemberLeft::class, OrganizationLeftWithoutOwner::class], $stage->events->classes());
    }

    public function testAnOrganizationAddedMeanwhileUnderTheSameIdentifierIsKept(): void
    {
        $store = $this->store();
        $elsewhere = $this->connect();
        $connection = $this->connection ?? throw new LogicException('No connection.');
        $connection->beginTransaction();
        self::assertNull($store->organization(self::id('o1')));
        new DbalOrganizationStore($elsewhere)->addOrganization(self::organization('o1', 'acme'));
        $elsewhere->close();

        try {
            $store->addOrganization(self::organization('o1', 'other'));
            self::fail('An organization was written over.');
        } catch (OrganizationExists) {
        }

        $connection->rollBack();
        self::assertEquals(self::organization('o1', 'acme'), $store->organization(self::id('o1')));
    }

    #[Override]
    protected function tearDown(): void
    {
        $this->connection?->close();
        $this->connection = null;
        $this->elsewhere?->close();
        $this->elsewhere = null;
    }

    #[Override]
    protected function store(): OrganizationStore
    {
        $connection = $this->connection ??= $this->connect();
        $store = new DbalOrganizationStore($connection);

        foreach (OrganizationTables::ALL as $table) {
            $connection->executeStatement('DROP TABLE IF EXISTS '.$table);
        }

        $manager = $connection->createSchemaManager();
        $manager->migrateSchema($store->configureSchema($manager->introspectSchema()));

        return $store;
    }

    /**
     * The services on two connections, and what to run on the second just before the first asks for a lock.
     *
     * @return array{Stage, Stage, BeforeLock}
     */
    private function twoStages(): array
    {
        $lock = new BeforeLock();
        $this->connection = $this->connect(new Configuration()->setMiddlewares([$lock]));
        $this->elsewhere = $this->connect();

        return [new Stage($this->store()), new Stage(new DbalOrganizationStore($this->elsewhere)), $lock];
    }

    private function connect(?Configuration $configuration = null): Connection
    {
        $url = getenv($this->variable());

        if (!\is_string($url) || '' === $url) {
            self::markTestSkipped(\sprintf('Set %s to run this test against a real server.', $this->variable()));
        }

        return DriverManager::getConnection(new DsnParser(['mysql' => 'pdo_mysql', 'postgresql' => 'pdo_pgsql', 'postgres' => 'pdo_pgsql'])->parse($url), $configuration);
    }
}
