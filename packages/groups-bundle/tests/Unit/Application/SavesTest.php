<?php

declare(strict_types=1);

namespace Phil\GroupsBundle\Tests\Unit\Application;

use DateTimeImmutable;
use DateTimeZone;
use Doctrine\DBAL\DriverManager;
use Doctrine\DBAL\Exception\DriverException;
use Doctrine\ORM\EntityManager;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\ORMSetup;
use Doctrine\ORM\Tools\SchemaTool;
use Override;
use Phil\GroupsBundle\Application\GroupModules;
use Phil\GroupsBundle\Application\GroupPages;
use Phil\GroupsBundle\Application\Groups;
use Phil\GroupsBundle\Application\Meetings;
use Phil\GroupsBundle\Domain\Contract\GroupRepositoryInterface;
use Phil\GroupsBundle\Domain\Enum\GroupRole;
use Phil\GroupsBundle\Domain\Enum\JoinPolicy;
use Phil\GroupsBundle\Domain\Enum\MembershipChange;
use Phil\GroupsBundle\Domain\Enum\MembershipStatus;
use Phil\GroupsBundle\Domain\Enum\Visibility;
use Phil\GroupsBundle\Domain\Event\MembershipChanged;
use Phil\GroupsBundle\Domain\Exception\ActionNotAllowed;
use Phil\GroupsBundle\Domain\Exception\LastOrganizer;
use Phil\GroupsBundle\Domain\Model\Group;
use Phil\GroupsBundle\Domain\Model\Membership;
use Phil\GroupsBundle\Infrastructure\Doctrine\DoctrineGroupRepository;
use Phil\GroupsBundle\Infrastructure\Doctrine\DoctrineMeetingRepository;
use Phil\GroupsBundle\Infrastructure\Memory\InMemoryMeetingRepository;
use Phil\GroupsBundle\Infrastructure\Policy\OpenCreationPolicy;
use Phil\GroupsBundle\Tests\Unit\Fixture\AssertsThrown;
use Phil\GroupsBundle\Tests\Unit\Fixture\RecordingDispatcher;
use Phil\GroupsBundle\Tests\Unit\Fixture\World;
use Phil\Spaces\Exception\UnknownModule;
use Phil\Spaces\InMemorySpaceStore;
use Phil\Spaces\ModuleRegistry;
use Phil\Spaces\Spaces;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use Psr\EventDispatcher\EventDispatcherInterface;
use Symfony\Component\Clock\MockClock;

/**
 * Every change the services make reaches the store: the repositories here forget what was not saved.
 */
#[CoversClass(Groups::class)]
#[CoversClass(Meetings::class)]
final class SavesTest extends TestCase
{
    use AssertsThrown;

    private EntityManager $entityManager;

    private Groups $service;

    private Meetings $meetings;

    private MockClock $clock;

    protected function setUp(): void
    {
        $configuration = ORMSetup::createAttributeMetadataConfig([\dirname(__DIR__, 3).'/src/Domain/Model'], true);
        $configuration->enableNativeLazyObjects(true);

        $this->entityManager = new EntityManager(DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true]), $configuration);
        new SchemaTool($this->entityManager)->createSchema($this->entityManager->getMetadataFactory()->getAllMetadata());

        $this->clock = new MockClock('2026-12-02 10:00:00 America/Toronto');
        $this->service = $this->groupsOver($this->entityManager);
        $this->meetings = new Meetings(new DoctrineMeetingRepository($this->entityManager), new DoctrineGroupRepository($this->entityManager), $this->service, $this->clock);
    }

    /**
     * @param list<string> $modules
     */
    private function groupsOver(EntityManager $entityManager, array $modules = [GroupModules::MEETINGS], ?EventDispatcherInterface $events = null): Groups
    {
        return new Groups(new DoctrineGroupRepository($entityManager), new DoctrineMeetingRepository($entityManager), new Spaces(new ModuleRegistry([GroupModules::meetings()]), new InMemorySpaceStore()), new OpenCreationPolicy(), $this->clock, $events, $modules);
    }

    /** Another request: its own objects, over the same rows. */
    private function anotherRequest(): Groups
    {
        return $this->groupsOver(new EntityManager($this->entityManager->getConnection(), $this->entityManager->getConfiguration()));
    }

    /**
     * @return list<int> the rows of the groups, the memberships, the meetings and the attendance
     */
    private function rows(): array
    {
        return array_map(
            fn (string $table): int => \count($this->entityManager->getConnection()->fetchFirstColumn('SELECT 1 FROM phil_groups_'.$table)),
            ['group', 'membership', 'meeting', 'attendance'],
        );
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

    public function testAGroupWhoseOrganizerIsNotSavedIsNotKept(): void
    {
        $this->entityManager->getConnection()->executeStatement("CREATE TRIGGER full BEFORE INSERT ON phil_groups_membership BEGIN SELECT RAISE(ABORT, 'full'); END");

        self::assertThrown(DriverException::class, 'full', fn (): Group => $this->service->create('ana', 'chess', 'Chess'));

        self::assertSame([0, 0, 0, 0], $this->rows());
    }

    public function testAGroupWhoseModuleIsUnknownIsNotKept(): void
    {
        $service = $this->groupsOver($this->entityManager, ['nowhere']);

        self::assertThrown(UnknownModule::class, 'nowhere', static fn (): Group => $service->create('ana', 'chess', 'Chess'));

        self::assertSame([0, 0, 0, 0], $this->rows());
    }

    public function testAGroupNotDeletedKeepsItsMeetings(): void
    {
        $group = $this->service->create('ana', 'chess', 'Chess');
        $meeting = $this->meetings->schedule($group->id(), 'ana', 'Weekly', $this->at('2026-12-01 19:00'));
        $this->meetings->record($meeting->id(), 'ana', $meeting->start(), 'ana', true);
        self::assertSame([1, 1, 1, 1], $this->rows());
        $this->entityManager->getConnection()->executeStatement("CREATE TRIGGER kept BEFORE DELETE ON phil_groups_group BEGIN SELECT RAISE(ABORT, 'kept'); END");

        self::assertThrown(DriverException::class, 'kept', fn () => $this->service->delete($group->id(), 'ana'));

        self::assertSame([1, 1, 1, 1], $this->rows());
    }

    public function testAnOrganizerNamedMeanwhileIsTheLastOne(): void
    {
        $id = $this->service->create('bo', 'chess', 'Chess')->id();
        $this->service->join($id, 'ana');
        self::assertSame(GroupRole::Member, $this->service->roleOf($id, 'ana'));

        $other = $this->anotherRequest();
        $other->changeRole($id, 'bo', 'ana', GroupRole::Organizer);
        $other->leave($id, 'bo');

        self::assertThrown(LastOrganizer::class, $id, fn () => $this->service->leave($id, 'ana'));
        self::assertTrue($this->entityManager->isOpen());
        $page = new GroupPages(new DoctrineGroupRepository($this->entityManager), new Spaces(new ModuleRegistry([GroupModules::meetings()]), new InMemorySpaceStore()))->page('chess', 'ana');
        self::assertSame(GroupRole::Organizer, $page->role());
    }

    public function testAnOrganizerWhoSteppedDownMeanwhileNoLongerActs(): void
    {
        $id = $this->service->create('bo', 'chess', 'Chess')->id();
        $this->service->join($id, 'ana');
        $this->service->join($id, 'cy');
        self::assertSame(GroupRole::Organizer, $this->service->roleOf($id, 'bo'));

        $other = $this->anotherRequest();
        $other->changeRole($id, 'bo', 'ana', GroupRole::Organizer);
        $other->changeRole($id, 'ana', 'bo', GroupRole::Member);

        foreach ([
            fn () => $this->service->remove($id, 'bo', 'cy'),
            fn (): Membership => $this->service->changeRole($id, 'bo', 'cy', GroupRole::Organizer),
            fn () => $this->service->delete($id, 'bo'),
        ] as $change) {
            self::assertThrown(ActionNotAllowed::class, 'Only an organizer', $change);
        }

        self::assertSame([1, 3, 0, 0], $this->rows());
    }

    public function testAPersonForgottenLeavesTheGroupOrphanedByTheRolesOfTheStore(): void
    {
        $id = $this->service->create('bo', 'chess', 'Chess')->id();
        $this->service->join($id, 'ana');

        $other = $this->anotherRequest();
        $other->changeRole($id, 'bo', 'ana', GroupRole::Organizer);
        $other->leave($id, 'bo');

        self::assertSame([$id], $this->service->forgetMember('ana'));
        self::assertSame([1, 0, 0, 0], $this->rows());
    }

    public function testARoleIsSavedInAStoreThatKeepsNothingByItself(): void
    {
        $chess = new Group('01JKGRP0000000000000000001', 'chess', 'Chess', '', Visibility::Public, JoinPolicy::Open, 'bo', $this->at('2026-12-01 10:00'));
        $member = new Membership($chess->id(), 'ana', GroupRole::Member, MembershipStatus::Active, $this->at('2026-12-01 10:00'));
        $store = $this->createMock(GroupRepositoryInterface::class);
        $store->method('transactional')->willReturnCallback(static fn (callable $work): mixed => $work());
        $store->method('lock')->willReturn($chess);
        $store->expects($this->atLeast(2))->method('currentMembership')->willReturnMap([
            [$chess->id(), 'bo', new Membership($chess->id(), 'bo', GroupRole::Organizer, MembershipStatus::Active, $this->at('2026-12-01 10:00'))],
            [$chess->id(), 'ana', $member],
        ]);
        $store->expects(self::once())->method('saveMembership')->with($member);

        $groups = new Groups($store, new InMemoryMeetingRepository(), new Spaces(new ModuleRegistry([]), new InMemorySpaceStore()), new OpenCreationPolicy(), $this->clock);
        $groups->changeRole($chess->id(), 'bo', 'ana', GroupRole::CoOrganizer);
    }

    public function testAListenerThatClearsTheEntityManagerDoesNotStopTheForgetting(): void
    {
        $this->service->create('ana', 'chess', 'Chess');
        $this->service->create('ana', 'go', 'Go');

        $clearing = new readonly class($this->entityManager) implements EventDispatcherInterface {
            public function __construct(private EntityManagerInterface $entityManager)
            {
            }

            #[Override]
            public function dispatch(object $event): object
            {
                $this->entityManager->clear();

                return $event;
            }
        };

        self::assertCount(2, $this->groupsOver($this->entityManager, events: $clearing)->forgetMember('ana'));
        self::assertSame([2, 0, 0, 0], $this->rows());
    }

    #[TestWith([true])]
    #[TestWith([false])]
    public function testAMembershipGoneBeforeItIsForgottenIsNotAnnouncedAndEndsTheListing(bool $groupLeft): void
    {
        $read = new Membership('01JKGRP0000000000000000001', 'ana', GroupRole::Organizer, MembershipStatus::Active, $this->at('2026-12-01 10:00'));
        $store = $this->createMock(GroupRepositoryInterface::class);
        $store->method('transactional')->willReturnCallback(static fn (callable $work): mixed => $work());
        $store->method('membershipsOf')->willReturnOnConsecutiveCalls([$read], []);
        $store->method('lock')->willReturn($groupLeft ? new Group('01JKGRP0000000000000000001', 'chess', 'Chess', '', Visibility::Public, JoinPolicy::Open, 'bo', $this->at('2026-12-01 10:00')) : null);
        $store->method('currentMembership')->willReturn(null);
        $store->expects(self::once())->method('removeMembership')->with($read);
        $events = new RecordingDispatcher();
        $groups = new Groups($store, new InMemoryMeetingRepository(), new Spaces(new ModuleRegistry([]), new InMemorySpaceStore()), new OpenCreationPolicy(), $this->clock, $events);

        self::assertSame([], $groups->forgetMember('ana'));
        self::assertSame([], $events->all());
    }

    public function testAMembershipWhoseGroupIsGoneIsForgottenWithoutOrphaningIt(): void
    {
        $world = new World();
        $world->groupRepository->saveMembership(new Membership('01JKGRP0000000000000000001', 'ana', GroupRole::Organizer, MembershipStatus::Active, $this->at('2026-12-01 10:00')));

        self::assertSame([], $world->groups->forgetMember('ana'));
        self::assertEquals([new MembershipChanged('01JKGRP0000000000000000001', 'ana', MembershipChange::Forgotten)], $world->events->all());
        self::assertSame([], $world->groupRepository->membershipsOf('ana', 10));
    }
}
