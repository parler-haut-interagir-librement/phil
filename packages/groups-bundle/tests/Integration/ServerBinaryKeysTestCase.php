<?php

declare(strict_types=1);

namespace Phil\GroupsBundle\Tests\Integration;

use DateTimeImmutable;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\DriverManager;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\DBAL\Tools\DsnParser;
use Doctrine\ORM\EntityManager;
use Doctrine\ORM\Events;
use Doctrine\ORM\ORMSetup;
use Doctrine\ORM\Tools\SchemaTool;
use Override;
use Phil\GroupsBundle\Domain\Enum\GroupRole;
use Phil\GroupsBundle\Domain\Enum\JoinPolicy;
use Phil\GroupsBundle\Domain\Enum\MembershipStatus;
use Phil\GroupsBundle\Domain\Enum\Visibility;
use Phil\GroupsBundle\Domain\Model\Attendance;
use Phil\GroupsBundle\Domain\Model\Group;
use Phil\GroupsBundle\Domain\Model\Meeting;
use Phil\GroupsBundle\Domain\Model\Membership;
use Phil\GroupsBundle\Infrastructure\Doctrine\BinaryKeysListener;
use Phil\GroupsBundle\Infrastructure\Doctrine\DoctrineGroupRepository;
use Phil\GroupsBundle\Infrastructure\Doctrine\DoctrineMeetingRepository;
use PHPUnit\Framework\TestCase;

/**
 * The tables of the version before on a real server, read from the environment, brought to the binary keys with their
 * rows kept: the memberships, the attendance and the groups of `Ann`, `ann`, `ánn` and `Ann` followed by a space stay
 * apart.
 */
abstract class ServerBinaryKeysTestCase extends TestCase
{
    protected const string GROUP = '01JKT00000000000000000000A';

    private const string MEETING = '01JKP00000000000000000000A';

    private const string OCCURRENCE = '2026-12-10T19:00:00Z';

    private ?Connection $connection = null;

    /**
     * The variable of the server's URL.
     */
    abstract protected function variable(): string;

    public function testAnInstallOfTheVersionBeforeIsMigratedWithItsRowsKept(): void
    {
        $before = $this->entityManager();
        $this->createTables($before);
        $this->populate($before);

        $connection = $before->getConnection();
        $read = static fn (): array => array_map(static fn (string $table): array => $connection->fetchAllAssociative('SELECT * FROM '.$table), ['phil_groups_attendance', 'phil_groups_group', 'phil_groups_meeting', 'phil_groups_membership']);
        $rows = $read();
        self::assertNotContains([], $rows);

        $entityManager = $this->entityManager(new BinaryKeysListener());
        $manager = $connection->createSchemaManager();

        foreach ($this->schema($entityManager)->getTables() as $table) {
            $name = $table->getObjectName()->getUnqualifiedName()->getValue();
            $manager->alterTable($manager->createComparator()->compareTables($manager->introspectTableByUnquotedName($name), $table));
            self::assertTrue($manager->createComparator()->compareTables($manager->introspectTableByUnquotedName($name), $table)->isEmpty(), $name);
        }

        self::assertEqualsCanonicalizing($rows, $read());

        $groups = new DoctrineGroupRepository($entityManager);
        $meetings = new DoctrineMeetingRepository($entityManager);
        $at = $this->at('2026-12-02');

        foreach (['ann', 'ánn', 'Ann '] as $member) {
            self::assertNull($groups->membership(self::GROUP, $member), $member);
            self::assertNull($meetings->attendanceOf(self::MEETING, self::OCCURRENCE, $member), $member);
            self::assertSame([[], []], [$groups->membershipsOf($member, 10), $meetings->attendanceOfMember($member, 10, 0)], $member);
            self::assertSame([0, 0], [$groups->replaceMember($member, 'former'), $meetings->replaceMember($member, 'former')], $member);
            $meetings->forgetMember($member);
        }

        $groups->saveMembership(new Membership(self::GROUP, 'ann', GroupRole::Member, MembershipStatus::Active, $at, 'ann'));
        $meetings->saveAttendance(new Attendance(self::MEETING, self::OCCURRENCE, 'ann', false, 'ann', $at));
        $entityManager->clear();

        self::assertSame([GroupRole::Organizer, GroupRole::Member], [$groups->membership(self::GROUP, 'Ann')?->role(), $groups->membership(self::GROUP, 'ann')?->role()]);
        self::assertSame([1, 1], [\count($groups->membershipsOf('Ann', 10)), \count($meetings->attendanceOfMember('Ann', 10, 0))]);
        self::assertSame([1, 1], [$groups->replaceMember('ann', 'former'), $meetings->replaceMember('ann', 'former')]);
        $meetings->forgetMember('ann');
        $entityManager->clear();

        self::assertNull($meetings->attendanceOf(self::MEETING, self::OCCURRENCE, 'ann'));
        self::assertTrue($meetings->attendanceOf(self::MEETING, self::OCCURRENCE, 'Ann')?->isPresent());
        self::assertSame([2, 3], [$groups->replaceMember('Ann', 'former'), $meetings->replaceMember('Ann', 'former')]);
    }

    public function testTheDateOfArrivalIsAddedToTheMembersOfTheVersionBefore(): void
    {
        $entityManager = $this->entityManager(new BinaryKeysListener());
        $this->createTables($entityManager);
        $this->populate($entityManager);
        $entityManager->persist(new Membership(self::GROUP, 'cy', GroupRole::Member, MembershipStatus::Requested, $this->at('2026-12-01')));
        $entityManager->flush();
        $entityManager->clear();

        $connection = $entityManager->getConnection();
        $connection->executeStatement('ALTER TABLE phil_groups_membership DROP COLUMN joined_at');

        $manager = $connection->createSchemaManager();
        $table = $this->schema($entityManager)->getTable('phil_groups_membership');
        $manager->alterTable($manager->createComparator()->compareTables($manager->introspectTableByUnquotedName('phil_groups_membership'), $table));
        // The statement of doc/installation.md, "Upgrading from 0.5".
        $connection->executeStatement("UPDATE phil_groups_membership SET joined_at = changed_at WHERE status = 'active'");

        $groups = new DoctrineGroupRepository($entityManager);
        $day = static fn (string $member): ?string => $groups->membership(self::GROUP, $member)?->joinedAt()?->format('Y-m-d H:i');
        self::assertSame(['2026-12-01 10:00', '2026-12-01 10:00', null], array_map($day, ['Ann', 'bob', 'cy']));
    }

    /**
     * The rows of `Ann` and of `bob`, written by the version before.
     */
    private function populate(EntityManager $entityManager): void
    {
        $at = $this->at('2026-12-01');
        $entityManager->persist(new Group(self::GROUP, 'club', 'Club', '', Visibility::Public, JoinPolicy::Open, 'Ann', $at));
        $entityManager->persist(new Meeting(self::MEETING, self::GROUP, 'Game night', $this->at('2026-12-10'), null, 60, null, 'Ann'));

        foreach (['Ann' => GroupRole::Organizer, 'bob' => GroupRole::Member] as $member => $role) {
            $entityManager->persist(new Membership(self::GROUP, $member, $role, MembershipStatus::Active, $at, 'bob' === $member ? 'Ann' : null));
            $entityManager->persist(new Attendance(self::MEETING, self::OCCURRENCE, $member, true, 'Ann', $at));
        }

        $entityManager->flush();
        $entityManager->clear();
    }

    #[Override]
    protected function tearDown(): void
    {
        $this->connection?->close();
        $this->connection = null;
    }

    /**
     * Without the listener, the mapping is that of the version before, whose keys kept the default collation.
     */
    protected function entityManager(?BinaryKeysListener $listener = null): EntityManager
    {
        $url = getenv($this->variable());

        if (!\is_string($url) || '' === $url) {
            self::markTestSkipped(\sprintf('Set %s to run this test against a real server.', $this->variable()));
        }

        $this->connection ??= DriverManager::getConnection(new DsnParser(['mysql' => 'pdo_mysql', 'postgresql' => 'pdo_pgsql', 'postgres' => 'pdo_pgsql'])->parse($url));
        $config = ORMSetup::createAttributeMetadataConfig([\dirname(__DIR__, 2).'/src/Domain/Model'], true);
        $config->enableNativeLazyObjects(true);

        $entityManager = new EntityManager($this->connection, $config);

        if ($listener instanceof BinaryKeysListener) {
            $entityManager->getEventManager()->addEventListener(Events::loadClassMetadata, $listener);
        }

        return $entityManager;
    }

    protected function createTables(EntityManager $entityManager): void
    {
        $tool = new SchemaTool($entityManager);
        $metadata = $entityManager->getMetadataFactory()->getAllMetadata();
        $tool->dropSchema($metadata);
        $tool->createSchema($metadata);
    }

    private function schema(EntityManager $entityManager): Schema
    {
        return new SchemaTool($entityManager)->getSchemaFromMetadata($entityManager->getMetadataFactory()->getAllMetadata());
    }

    protected function at(string $day): DateTimeImmutable
    {
        return new DateTimeImmutable($day.' 10:00:00 UTC');
    }
}
