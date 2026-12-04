<?php

declare(strict_types=1);

namespace Phil\MilestonesBundle\Tests\Functional;

use DateTimeImmutable;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Tools\SchemaTool;
use Override;
use Phil\Milestones\MilestoneUnlocked;
use Phil\MilestonesBundle\Application\Message\CountTowardGoal;
use Phil\MilestonesBundle\Application\Milestones;
use Phil\MilestonesBundle\Domain\Event\GoalClosed;
use Phil\MilestonesBundle\Domain\Model\GoalRecord;
use Phil\MilestonesBundle\PhilMilestonesBundle;
use Phil\MilestonesBundle\Tests\Functional\App\MemberJoined;
use Phil\MilestonesBundle\Tests\Functional\App\OrderPaid;
use Phil\MilestonesBundle\Tests\Functional\App\RecordedEvents;
use Phil\MilestonesBundle\Tests\Functional\App\TestKernel;
use PHPUnit\Framework\Attributes\CoversClass;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Component\HttpKernel\KernelInterface;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Contracts\EventDispatcher\EventDispatcherInterface;
use Twig\Environment;

#[CoversClass(PhilMilestonesBundle::class)]
final class MilestonesBundleTest extends KernelTestCase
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
        $entityManager = $this->service('doctrine.orm.entity_manager', EntityManagerInterface::class);
        new SchemaTool($entityManager)->createSchema($entityManager->getMetadataFactory()->getAllMetadata());
    }

    /**
     * @template T of object
     *
     * @param class-string<T> $class
     *
     * @return T
     */
    private function service(string $id, string $class): object
    {
        $service = self::getContainer()->get($id);
        self::assertInstanceOf($class, $service);

        return $service;
    }

    public function testTheApplicationsEventsAndMessagesCountTowardTheGoalsOnDoctrine(): void
    {
        $events = $this->service('event_dispatcher', EventDispatcherInterface::class);
        $events->dispatch(new MemberJoined('m-1'));
        $events->dispatch(new MemberJoined('m-2'));
        $events->dispatch(new OrderPaid(60_000));
        $this->service('messenger.default_bus', MessageBusInterface::class)->dispatch(new CountTowardGoal('pledges', 40_000));

        $milestones = $this->service(Milestones::class, Milestones::class);
        self::assertSame(2, $milestones->progress('members')->value);
        self::assertSame(100_000, $milestones->progress('pledges')->value);

        $at = new DateTimeImmutable('2026-12-01 15:00:00 UTC');
        self::assertEquals([
            new MilestoneUnlocked('members', 'two', $at, false),
            new MilestoneUnlocked('pledges', 'first-thousand', $at, false),
        ], $this->service(RecordedEvents::class, RecordedEvents::class)->events);

        $record = $this->service('doctrine.orm.entity_manager', EntityManagerInterface::class)->find(GoalRecord::class, 'members');
        self::assertSame(2, $record?->value());
        self::assertSame(['two'], $record->unlocks()->ids());
    }

    public function testTheCommandsUnlockAndCloseAndTheBarShowsWhereAGoalStands(): void
    {
        self::assertInstanceOf(KernelInterface::class, self::$kernel);
        $application = new Application(self::$kernel);

        $set = new CommandTester($application->find('phil:milestones:set'));
        self::assertSame(0, $set->execute(['goal' => 'members', 'value' => '3']));

        $unlock = new CommandTester($application->find('phil:milestones:unlock'));
        self::assertSame(0, $unlock->execute(['goal' => 'members', 'milestone' => 'ten']));

        $close = new CommandTester($application->find('phil:milestones:close'));
        self::assertSame(0, $close->execute(['goal' => 'members']));

        $events = $this->service(RecordedEvents::class, RecordedEvents::class)->events;
        self::assertInstanceOf(GoalClosed::class, $events[2] ?? null);

        $html = $this->service('twig', Environment::class)->createTemplate('{{ milestones_bar("members", {title: "Members"}) }}')->render();
        self::assertStringContainsString('<h2 id="milestones-members" class="milestones-title">Members</h2>', $html);
        self::assertStringContainsString('<span class="milestones-label">Two members</span>', $html);
        self::assertStringContainsString('Every published milestone is reached', $html);
    }
}
