<?php

declare(strict_types=1);

namespace Phil\GroupsBundle\Tests\Unit\Application;

use DateTimeImmutable;
use DateTimeZone;
use Doctrine\DBAL\DriverManager;
use Doctrine\ORM\EntityManager;
use Doctrine\ORM\ORMSetup;
use Doctrine\ORM\Tools\SchemaTool;
use Phil\GroupsBundle\Application\GroupModules;
use Phil\GroupsBundle\Application\Groups;
use Phil\GroupsBundle\Application\Meetings;
use Phil\GroupsBundle\Domain\Enum\GroupRole;
use Phil\GroupsBundle\Domain\Enum\JoinPolicy;
use Phil\GroupsBundle\Domain\Enum\Visibility;
use Phil\GroupsBundle\Infrastructure\Doctrine\DoctrineGroupRepository;
use Phil\GroupsBundle\Infrastructure\Doctrine\DoctrineMeetingRepository;
use Phil\GroupsBundle\Infrastructure\Policy\OpenCreationPolicy;
use Phil\Spaces\InMemorySpaceStore;
use Phil\Spaces\ModuleRegistry;
use Phil\Spaces\Spaces;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;

/**
 * Every change the services make reaches the store: the repositories here forget what was not saved.
 */
#[CoversClass(Groups::class)]
#[CoversClass(Meetings::class)]
final class SavesTest extends TestCase
{
    private EntityManager $entityManager;

    private Groups $service;

    private Meetings $meetings;

    protected function setUp(): void
    {
        $configuration = ORMSetup::createAttributeMetadataConfig([\dirname(__DIR__, 3).'/src/Domain/Model'], true);
        $configuration->enableNativeLazyObjects(true);

        $this->entityManager = new EntityManager(DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true]), $configuration);
        new SchemaTool($this->entityManager)->createSchema($this->entityManager->getMetadataFactory()->getAllMetadata());

        $clock = new MockClock('2026-12-02 10:00:00 America/Toronto');
        $groupStore = new DoctrineGroupRepository($this->entityManager);
        $meetingStore = new DoctrineMeetingRepository($this->entityManager);
        $this->service = new Groups($groupStore, $meetingStore, new Spaces(new ModuleRegistry([GroupModules::meetings()]), new InMemorySpaceStore()), new OpenCreationPolicy(), $clock, null, [GroupModules::MEETINGS]);
        $this->meetings = new Meetings($meetingStore, $groupStore, $this->service, $clock);
    }

    private function at(string $time): DateTimeImmutable
    {
        return new DateTimeImmutable($time, new DateTimeZone('America/Toronto'));
    }

    private function titleOf(string $id): ?string
    {
        return new DoctrineMeetingRepository($this->entityManager)->find($id)?->title();
    }

    public function testAGroupRevisedIsSaved(): void
    {
        $group = $this->service->create('ana', 'chess', 'Chess', '', Visibility::Public, JoinPolicy::Open);
        $this->service->revise($group->id(), 'ana', 'chess', 'Chess club', '', Visibility::Public, JoinPolicy::Open);
        $this->entityManager->clear();

        self::assertSame('Chess club', new DoctrineGroupRepository($this->entityManager)->find($group->id())?->name());
    }

    public function testAMembershipIsSavedWhenItJoinsAndWhenItsRoleChanges(): void
    {
        $group = $this->service->create('ana', 'chess', 'Chess', '', Visibility::Public, JoinPolicy::Open);
        $this->service->join($group->id(), 'bo');
        $this->entityManager->clear();
        self::assertSame(GroupRole::Member, $this->service->roleOf($group->id(), 'bo'));

        $this->service->changeRole($group->id(), 'ana', 'bo', GroupRole::CoOrganizer);
        $this->entityManager->clear();
        self::assertSame(GroupRole::CoOrganizer, $this->service->roleOf($group->id(), 'bo'));
    }

    public function testAMeetingIsSavedWhenItIsScheduledAndWhenItIsRescheduled(): void
    {
        $group = $this->service->create('ana', 'chess', 'Chess', '', Visibility::Public, JoinPolicy::Open);
        $meeting = $this->meetings->schedule($group->id(), 'ana', 'Weekly', $this->at('2026-12-08 19:00'));
        $this->entityManager->clear();
        self::assertSame('Weekly', $this->titleOf($meeting->id()));

        $this->meetings->reschedule($meeting->id(), 'ana', 'Weekly game', $this->at('2026-12-08 19:00'), null, 120, null);
        $this->entityManager->clear();
        self::assertSame('Weekly game', $this->titleOf($meeting->id()));
    }
}
