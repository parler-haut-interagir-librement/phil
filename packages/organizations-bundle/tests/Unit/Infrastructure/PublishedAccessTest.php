<?php

declare(strict_types=1);

namespace Phil\OrganizationsBundle\Tests\Unit\Infrastructure;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\DriverManager;
use Phil\AccessBundle\Application\AccessModel;
use Phil\AccessBundle\Domain\ValueObject\SharingLevels;
use Phil\AccessBundle\Infrastructure\Dbal\DbalSubjectErasure;
use Phil\AccessBundle\Infrastructure\Dbal\DbalTuplePartitions;
use Phil\OrganizationsBundle\Application\MemberErasure;
use Phil\OrganizationsBundle\Application\RoleCatalog;
use Phil\OrganizationsBundle\Application\UnitOfWork;
use Phil\OrganizationsBundle\Domain\Model\Organization;
use Phil\OrganizationsBundle\Infrastructure\Access\AccessSync;
use Phil\OrganizationsBundle\Infrastructure\Access\MembershipTuples;
use Phil\OrganizationsBundle\Infrastructure\Access\OrganizationRelations;
use Phil\OrganizationsBundle\Infrastructure\Console\SyncAccessCommand;
use Phil\OrganizationsBundle\Infrastructure\Dbal\DbalOrganizationStore;
use Phil\OrganizationsBundle\Infrastructure\Dbal\OrganizationTables;
use Phil\OrganizationsBundle\Tests\Fixtures\ChosenPartition;
use Phil\OrganizationsBundle\Tests\Fixtures\RacingStore;
use Phil\OrganizationsBundle\Tests\Fixtures\Stage;
use Phil\Resource\ResourceReference;
use Phil\ResourcePermissions\Dbal\DbalTupleStore;
use Phil\ResourcePermissions\Exception\UnscopedTuples;
use Phil\ResourcePermissions\RelationTuple;
use Phil\ResourcePermissions\RelationWriter;
use Phil\ResourcePermissions\Subject;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;

/**
 * The memberships and the tuples in one database: they change together or not at all, and the command brings the tuples
 * back when they do not say the same.
 */
#[CoversClass(AccessSync::class)]
#[CoversClass(MemberErasure::class)]
#[CoversClass(MembershipTuples::class)]
#[CoversClass(OrganizationRelations::class)]
#[CoversClass(SyncAccessCommand::class)]
#[CoversClass(UnitOfWork::class)]
final class PublishedAccessTest extends TestCase
{
    private Connection $connection;

    private DbalOrganizationStore $store;

    private DbalTupleStore $tuples;

    private ChosenPartition $scope;

    protected function setUp(): void
    {
        $this->connection = DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true]);
        $this->store = new DbalOrganizationStore($this->connection);
        $manager = $this->connection->createSchemaManager();
        $manager->migrateSchema($this->store->configureSchema($manager->introspectSchema()));

        $this->scope = new ChosenPartition();
        $this->tuples = new DbalTupleStore($this->connection, new Stage()->clock, scope: $this->scope);

        foreach ($this->tuples->schemaUpdate() as $sql) {
            $this->connection->executeStatement($sql);
        }
    }

    public function testARemovalOutsideAnyTenantIsRefusedWhole(): void
    {
        $stage = $this->stage();
        $acme = $stage->acme();
        $this->scope->partition = null;

        try {
            $stage->members->remove($acme->id, Stage::member('ann'), Stage::member('bob'));
            self::fail('A member was removed and their rights left in place.');
        } catch (UnscopedTuples) {
        }

        self::assertNotNull($stage->members->membership($acme->id, Stage::member('bob')));
        self::assertSame([], $stage->events->events);

        $this->scope->partition = '';
        $stage->members->remove($acme->id, Stage::member('ann'), Stage::member('bob'));
        self::assertSame([], $this->held('bob'));
    }

    public function testAnErasureTakesTheRightsAwayInEveryTenantFromOutsideAny(): void
    {
        $stage = $this->stage();
        $this->scope->partition = 'east';
        $stage->acme();

        $this->scope->partition = 'west';
        $other = $stage->organizations->create('Other', Stage::member('ann'));
        $stage->members->add($other->id, Stage::member('ann'), Stage::member('bob'), ['admin']);
        $this->tuples->update([], [$this->tuple('page', 'p1', 'view', 'bob')]);
        self::assertCount(3, $this->held('bob'));

        $this->scope->partition = null;

        $stage->erasure->erase(Stage::member('bob'));

        self::assertSame([], $stage->organizations->ofMember(Stage::member('bob')));
        self::assertSame(['west page:p1#view'], $this->held('bob'), "What another module gave is not the organizations' to take.");
    }

    public function testAnErasureRunAgainTakesTheRightsNoMembershipExplains(): void
    {
        $stage = $this->stage();
        $acme = $stage->acme();
        $this->store->deleteMembership($acme->id, Stage::member('bob'));
        self::assertNotSame([], $this->held('bob'));
        $this->connection->insert(OrganizationTables::TEAM_MEMBER, ['team_id' => 'gone', 'organization_id' => $acme->id->value, 'member_id' => 'bob', 'roles' => 'member', 'joined_at' => 0]);

        $stage->erasure->erase(Stage::member('bob'));

        self::assertSame([], $this->held('bob'));
        self::assertSame([], $this->store->teamMembershipsOf(Stage::member('bob')), 'Not even in a team that is gone.');
    }

    public function testTheSyncLocksTheOrganization(): void
    {
        $store = new RacingStore();
        $acme = new Stage($store)->acme();
        $store->locks = 0;
        $relations = $this->relations();

        self::assertSame([3, 0], new AccessSync($store, $this->writer($relations), $this->tuples, $relations)->sync($acme->id));
        self::assertSame(1, $store->locks);
    }

    public function testAnErasureWithoutTheTableOfTheTuplesFollowsItsEvents(): void
    {
        $stage = $this->stage(everywhere: false);
        $stage->acme();

        $stage->erasure->erase(Stage::member('bob'));

        self::assertSame([], $this->held('bob'));
        self::assertNotSame([], $this->held('ann'));
    }

    public function testARoleGoneFromTheConfigurationHoldsBackNoRemoval(): void
    {
        $stage = $this->stage();
        $acme = $stage->acme();
        $stage->members->changeRoles($acme->id, Stage::member('ann'), Stage::member('bob'), ['admin', 'billing']);
        self::assertCount(2, $this->held('bob'));

        $this->stage(RoleCatalog::organization())->members->remove($acme->id, Stage::member('ann'), Stage::member('bob'));

        self::assertSame([], $this->held('bob'));
    }

    public function testTheSyncWritesWhatIsMissingAndDeletesWhatIsLeft(): void
    {
        $stage = $this->stage();
        $acme = $this->furnished($stage);
        $expected = $this->all();
        self::assertCount(12, $expected);
        $sync = $this->sync();
        self::assertSame([0, 0], $sync->sync($acme->id));

        $this->connection->executeStatement('DELETE FROM '.DbalTupleStore::TABLE);
        self::assertSame([12, 0], $sync->sync($acme->id));
        self::assertSame($expected, $this->all());

        $id = $acme->id->value;
        $team = $stage->store->teams($acme->id)[0]->id->value;
        $unit = $stage->unitStore->units($acme->id)[0]->id->value;
        $this->tuples->update([], [
            $this->tuple('organization', $id, 'admin', 'zed'),
            $this->tuple('organization', $id, 'billing', 'zed'),
            $this->tuple('team', $team, 'maintainer', 'zed'),
            $this->tuple('unit', $unit, 'manager', 'zed'),
            new RelationTuple(ResourceReference::of('unit', $unit), 'parent', Subject::of(ResourceReference::of('unit', 'gone'))),
            new RelationTuple(ResourceReference::of('team', 'gone'), 'organization', Subject::of(ResourceReference::of('organization', $id))),
            $this->tuple('team', 'gone', 'maintainer', 'cam'),
            new RelationTuple(ResourceReference::of('organization', $id), 'owner', Subject::of(ResourceReference::of('member', 'ann')), $stage->clock->now()->modify('+1 day')),
        ]);
        self::assertSame([1, 8], $sync->sync($acme->id));
        self::assertSame($expected, $this->all());
        self::assertNull($this->tuples->subjects(ResourceReference::of('organization', $id), 'owner', 1)[0]->expiresAt);
    }

    public function testTheSyncTakesAwayARoleTheConfigurationLost(): void
    {
        $stage = $this->stage();
        $acme = $stage->acme();
        $stage->members->changeRoles($acme->id, Stage::member('ann'), Stage::member('bob'), ['admin', 'billing']);

        self::assertSame([0, 1], $this->sync(RoleCatalog::organization())->sync($acme->id));
        self::assertSame([' organization:'.$acme->id->value.'#admin'], $this->held('bob'));
    }

    public function testTheSyncReadsEveryPageOfTheMembers(): void
    {
        $acme = $this->furnished(new Stage($this->store));
        $unit = $this->store->units($acme->id)[0]->id->value;
        $rows = [];

        for ($i = 0; $i < 1000; ++$i) {
            $rows[] = \sprintf("('%s', 'm%04d', 'member', 'added', 0)", $acme->id->value, $i);
        }

        $this->connection->executeStatement('INSERT INTO phil_organization_member (organization_id, member_id, roles, method, joined_at) VALUES '.implode(', ', $rows));
        $this->connection->executeStatement(\sprintf("INSERT INTO phil_organization_unit_member (unit_id, organization_id, member_id, roles, joined_at) SELECT '%s', organization_id, member_id, 'member', 0 FROM phil_organization_member WHERE member_id LIKE 'm%%'", $unit));

        self::assertSame([2012, 0], $this->sync()->sync($acme->id));
        self::assertSame([0, 0], $this->sync()->sync($acme->id));
    }

    public function testTheSyncLeavesTheUnitsOutOfAModelThatHasNone(): void
    {
        $acme = $this->furnished(new Stage($this->store));

        self::assertSame([7, 0], $this->sync(units: false)->sync($acme->id));
        self::assertSame([], array_filter($this->all(), static fn (string $tuple): bool => str_starts_with($tuple, ' unit:')));

        $without = new AccessSync($this->store, $this->writer($this->relations()), $this->tuples, $this->relations());
        self::assertSame([0, 0], $without->sync($acme->id));
    }

    public function testTheCommand(): void
    {
        $stage = new Stage($this->store);
        $acme = $stage->acme();
        $other = $stage->organizations->create('Other', Stage::member('ann'));
        $tester = new CommandTester(new SyncAccessCommand($stage->organizations, $this->sync(), $this->scope));

        self::assertSame(Command::SUCCESS, $tester->execute(['organizations' => ['acme-guild']]));
        self::assertSame('acme-guild: 3 written, 0 deleted'.\PHP_EOL, $tester->getDisplay());
        self::assertSame(Command::SUCCESS, $tester->execute(['--all' => true]));
        self::assertSame('acme-guild: 0 written, 0 deleted'.\PHP_EOL.'other: 1 written, 0 deleted'.\PHP_EOL, $tester->getDisplay());

        self::assertSame(Command::SUCCESS, $tester->execute(['organizations' => [$other->id->value, $acme->id->value]]));
        self::assertSame('other: 0 written, 0 deleted'.\PHP_EOL.'acme-guild: 0 written, 0 deleted'.\PHP_EOL, $tester->getDisplay());

        self::assertSame(Command::FAILURE, $tester->execute(['organizations' => ['ghost']]));
        self::assertSame('No organization "ghost".'.\PHP_EOL, $tester->getDisplay());

        foreach ([[], ['organizations' => ['other'], '--all' => true]] as $input) {
            self::assertSame(Command::INVALID, $tester->execute($input));
            self::assertSame('Give the organizations, or --all.'.\PHP_EOL, $tester->getDisplay());
        }
    }

    public function testTheCommandReadsEveryPageOfTheOrganizations(): void
    {
        $rows = [];

        for ($i = 0; $i <= 1000; ++$i) {
            $rows[] = \sprintf("('o%1\$04d', 'Org', 'org-%1\$04d', 0)", $i);
        }

        $this->connection->executeStatement('INSERT INTO phil_organization (id, name, slug, created_at) VALUES '.implode(', ', $rows));
        $tester = new CommandTester(new SyncAccessCommand(new Stage($this->store)->organizations, $this->sync(), $this->scope));

        self::assertSame(Command::SUCCESS, $tester->execute(['--all' => true]));
        self::assertSame(1001, substr_count($tester->getDisplay(), ': 0 written, 0 deleted'));
        self::assertStringContainsString('org-1000: ', $tester->getDisplay());
    }

    public function testTheCommandWritesToItsTenantAlone(): void
    {
        $stage = new Stage($this->store);
        $stage->acme();

        $tester = new CommandTester(new SyncAccessCommand($stage->organizations, $this->sync(), $this->scope));

        foreach (['--all' => true, 'organizations' => ['acme-guild']] as $name => $value) {
            $this->scope->partition = null;
            self::assertSame(Command::FAILURE, $tester->execute([$name => $value]));
            self::assertSame('No tenant is active.'.\PHP_EOL, $tester->getDisplay());
        }

        $this->scope->partition = 'east';
        self::assertSame(Command::INVALID, $tester->execute(['--all' => true]));
        self::assertSame('The tuples are partitioned by tenant: give the organizations of this tenant rather than --all.'.\PHP_EOL, $tester->getDisplay());
        self::assertSame([], $this->all());

        self::assertSame(Command::SUCCESS, $tester->execute(['organizations' => ['acme-guild']]));
        self::assertCount(3, $this->all());
        self::assertStringStartsWith('east ', $this->all()[0]);
    }

    /**
     * `Acme` with a team of two, a unit of one and a unit under it: twelve tuples.
     */
    private function furnished(Stage $stage): Organization
    {
        $acme = $stage->acme();
        $ann = Stage::member('ann');
        $team = $stage->teams->create($acme->id, $ann, 'Design');
        $stage->teams->addMember($team->id, $ann, Stage::member('bob'), ['maintainer', 'member']);
        $stage->teams->addMember($team->id, $ann, Stage::member('cam'), ['member']);

        $sales = $stage->units->create($acme->id, $ann, 'Sales');
        $stage->units->addMember($sales->id, $ann, Stage::member('cam'), ['instructor', 'manager']);
        $stage->units->create($acme->id, $ann, 'East', $sales->id);

        return $acme;
    }

    private function stage(?RoleCatalog $roles = null, bool $everywhere = true): Stage
    {
        $relations = $this->relations($roles);
        $erasure = $everywhere ? new DbalSubjectErasure($this->connection, DbalTupleStore::TABLE, new DbalTuplePartitions($this->connection, DbalTupleStore::TABLE)) : null;

        return new Stage($this->store, $roles, access: new MembershipTuples($this->writer($relations), $this->tuples, $relations, $erasure));
    }

    private function sync(?RoleCatalog $roles = null, bool $units = true): AccessSync
    {
        $relations = $this->relations($roles, $units);

        return new AccessSync($this->store, $this->writer($relations), $this->tuples, $relations, $this->store);
    }

    private function relations(?RoleCatalog $roles = null, bool $units = true): OrganizationRelations
    {
        $stage = new Stage();

        return new OrganizationRelations($roles ?? $stage->roles, $stage->teamRoles, unitRoles: $units ? $stage->unitRoles : null);
    }

    private function writer(OrganizationRelations $relations): RelationWriter
    {
        return new RelationWriter(AccessModel::create(['page'], SharingLevels::of(['view']), [$relations]), $this->tuples);
    }

    private function tuple(string $kind, string $id, string $relation, string $member): RelationTuple
    {
        return new RelationTuple(ResourceReference::of($kind, $id), $relation, Subject::of(ResourceReference::of('member', $member)));
    }

    /**
     * @return list<string> what the member holds, in every partition
     */
    private function held(string $member): array
    {
        return $this->rows("SELECT scope || ' ' || object_kind || ':' || object_id || '#' || relation FROM ".DbalTupleStore::TABLE." WHERE subject_kind = 'member' AND subject_id = ? ORDER BY 1", [$member]);
    }

    /**
     * @return list<string> every tuple, in every partition
     */
    private function all(): array
    {
        return $this->rows("SELECT scope || ' ' || object_kind || ':' || object_id || '#' || relation || '@' || subject_kind || ':' || subject_id FROM ".DbalTupleStore::TABLE.' ORDER BY 1', []);
    }

    /**
     * @param list<string> $parameters
     *
     * @return list<string>
     */
    private function rows(string $sql, array $parameters): array
    {
        return array_map(static fn (mixed $row): string => \is_string($row) ? $row : '', $this->connection->fetchFirstColumn($sql, $parameters));
    }
}
