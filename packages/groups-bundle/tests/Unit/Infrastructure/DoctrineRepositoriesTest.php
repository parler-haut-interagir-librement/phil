<?php

declare(strict_types=1);

namespace Phil\GroupsBundle\Tests\Unit\Infrastructure;

use DateTimeImmutable;
use Doctrine\DBAL\DriverManager;
use Doctrine\DBAL\Exception\DriverException;
use Doctrine\ORM\EntityManager;
use Doctrine\ORM\ORMSetup;
use Doctrine\ORM\Tools\SchemaTool;
use Override;
use Phil\GroupsBundle\Domain\Contract\GroupRepositoryInterface;
use Phil\GroupsBundle\Domain\Contract\MeetingRepositoryInterface;
use Phil\GroupsBundle\Domain\Enum\GroupRole;
use Phil\GroupsBundle\Domain\Enum\JoinPolicy;
use Phil\GroupsBundle\Domain\Enum\MembershipStatus;
use Phil\GroupsBundle\Domain\Enum\Visibility;
use Phil\GroupsBundle\Domain\Model\Attendance;
use Phil\GroupsBundle\Domain\Model\Group;
use Phil\GroupsBundle\Domain\Model\Meeting;
use Phil\GroupsBundle\Domain\Model\Membership;
use Phil\GroupsBundle\Infrastructure\Doctrine\DoctrineGroupRepository;
use Phil\GroupsBundle\Infrastructure\Doctrine\DoctrineMeetingRepository;
use Phil\GroupsBundle\Tests\Unit\Fixture\AssertsThrown;
use PHPUnit\Framework\Attributes\CoversClass;

#[CoversClass(DoctrineGroupRepository::class)]
#[CoversClass(DoctrineMeetingRepository::class)]
final class DoctrineRepositoriesTest extends RepositoryContract
{
    use AssertsThrown;

    private EntityManager $entityManager;

    #[Override]
    protected function setUp(): void
    {
        $configuration = ORMSetup::createAttributeMetadataConfig([\dirname(__DIR__, 3).'/src/Domain/Model'], true);
        $configuration->enableNativeLazyObjects(true);

        $this->entityManager = new EntityManager(DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true]), $configuration);
        new SchemaTool($this->entityManager)->createSchema($this->entityManager->getMetadataFactory()->getAllMetadata());
    }

    #[Override]
    protected function groupStore(): GroupRepositoryInterface
    {
        return new DoctrineGroupRepository($this->entityManager);
    }

    #[Override]
    protected function meetingStore(): MeetingRepositoryInterface
    {
        return new DoctrineMeetingRepository($this->entityManager);
    }

    #[Override]
    protected function refresh(): void
    {
        $this->entityManager->clear();
    }

    public function testTheTables(): void
    {
        self::assertSame(
            ['phil_groups_group', 'phil_groups_membership', 'phil_groups_meeting', 'phil_groups_attendance'],
            array_map(fn (string $class): string => $this->entityManager->getClassMetadata($class)->getTableName(), [Group::class, Membership::class, Meeting::class, Attendance::class]),
        );
    }

    public function testAMeetingSavedAloneIsFlushed(): void
    {
        $this->meetingStore()->save(new Meeting(self::MEETING, self::CHESS, 'Weekly', new DateTimeImmutable('2026-12-08 19:00'), null, 120, null, 'ana'));
        $this->refresh();

        self::assertSame('Weekly', $this->meetingStore()->find(self::MEETING)?->title());
    }

    /**
     * SQLite has no FOR UPDATE: the lock is the write that comes first.
     */
    public function testAnotherRequestDoesNotWriteWhileTheLockIsHeld(): void
    {
        $file = tempnam(sys_get_temp_dir(), 'phil-lock-');
        self::assertIsString($file);

        try {
            [$first, $second] = array_map(function () use ($file): EntityManager {
                $connection = DriverManager::getConnection(['driver' => 'pdo_sqlite', 'path' => $file]);
                $connection->executeStatement('PRAGMA busy_timeout = 0');

                return new EntityManager($connection, $this->entityManager->getConfiguration());
            }, [1, 2]);
            new SchemaTool($first)->createSchema($first->getMetadataFactory()->getAllMetadata());
            new DoctrineGroupRepository($first)->save(new Group(self::CHESS, 'chess', 'Chess', '', Visibility::Public, JoinPolicy::Open, 'ana', new DateTimeImmutable('2026-12-01 10:00:00')));

            new DoctrineGroupRepository($first)->transactional(static function () use ($first, $second): void {
                new DoctrineGroupRepository($first)->lock(self::CHESS);
                $late = new DoctrineGroupRepository($second);
                self::assertThrown(DriverException::class, 'database is locked', static fn (): mixed => $late->transactional(static fn (): ?Group => $late->lock(self::CHESS)));
            });
        } finally {
            unlink($file);
        }
    }

    public function testAChangeReadsWhatAnotherRequestWrote(): void
    {
        $at = new DateTimeImmutable('2026-12-01 10:00:00');
        $store = $this->groupStore();
        $group = new Group(self::CHESS, 'chess', 'Chess', '', Visibility::Public, JoinPolicy::Open, 'ana', $at);
        $store->save($group);
        $store->saveMembership(new Membership(self::CHESS, 'bo', GroupRole::Member, MembershipStatus::Active, $at));

        $connection = $this->entityManager->getConnection();
        $connection->executeStatement("UPDATE phil_groups_group SET name = 'Chess club'");
        $connection->executeStatement("UPDATE phil_groups_membership SET role = 'organizer'");

        self::assertSame(GroupRole::Member, $store->membership(self::CHESS, 'bo')?->role());
        self::assertSame(
            ['Chess club', GroupRole::Organizer],
            $store->transactional(static fn (): array => [$store->lock(self::CHESS)?->name(), $store->currentMembership(self::CHESS, 'bo')?->role()]),
        );
    }
}
