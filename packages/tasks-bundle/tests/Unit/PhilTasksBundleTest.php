<?php

declare(strict_types=1);

namespace Phil\TasksBundle\Tests\Unit;

use Phil\TasksBundle\Application\Boards;
use Phil\TasksBundle\Application\Contract\TeamPolicyInterface;
use Phil\TasksBundle\Application\TaskDetails;
use Phil\TasksBundle\Application\TaskMaintenance;
use Phil\TasksBundle\Application\Tasks;
use Phil\TasksBundle\Application\TaskViews;
use Phil\TasksBundle\Domain\Contract\TaskRepositoryInterface;
use Phil\TasksBundle\Infrastructure\Doctrine\DbalTaskRepository;
use Phil\TasksBundle\Infrastructure\Doctrine\TaskSchemaListener;
use Phil\TasksBundle\Infrastructure\Memory\InMemoryTaskRepository;
use Phil\TasksBundle\Infrastructure\Policy\OpenTeamPolicy;
use Phil\TasksBundle\Infrastructure\Privacy\TasksPrivacy;
use Phil\TasksBundle\PhilTasksBundle;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\Clock;
use Symfony\Component\Config\Definition\Exception\InvalidConfigurationException;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\DependencyInjection\Extension\ExtensionInterface;
use Symfony\Component\DependencyInjection\Reference;

#[CoversClass(PhilTasksBundle::class)]
final class PhilTasksBundleTest extends TestCase
{
    public function testTheConfigurationIsEnabledByDefault(): void
    {
        self::assertTrue($this->load([])->getParameter('phil_tasks.enabled'));
    }

    public function testADisabledBundleRegistersNoService(): void
    {
        $container = $this->load([['enabled' => false]]);

        self::assertFalse($container->getParameter('phil_tasks.enabled'));
        self::assertFalse($container->has(Tasks::class));
        self::assertFalse($container->has(TaskRepositoryInterface::class));
    }

    public function testTheAlias(): void
    {
        self::assertSame('phil_tasks', $this->extension()->getAlias());
    }

    public function testTheDefaults(): void
    {
        $container = $this->load([]);

        self::assertSame(DbalTaskRepository::class, (string) $container->getAlias(TaskRepositoryInterface::class));
        self::assertSame(['doctrine.dbal.default_connection'], array_map($this->reference(...), $container->getDefinition(DbalTaskRepository::class)->getArguments()));
        self::assertSame(['doctrine.dbal.default_connection'], array_map($this->reference(...), $container->getDefinition(TaskSchemaListener::class)->getArguments()));
        self::assertSame([['event' => 'postGenerateSchema', 'connection' => 'default']], $container->getDefinition(TaskSchemaListener::class)->getTag('doctrine.event_listener'));
        self::assertSame(OpenTeamPolicy::class, (string) $container->getAlias(TeamPolicyInterface::class));
        self::assertTrue($container->hasDefinition(OpenTeamPolicy::class));

        $common = [TaskRepositoryInterface::class, TeamPolicyInterface::class, 'phil_tasks.clock', 'event_dispatcher'];
        $boards = $container->getDefinition(Boards::class)->getArguments();
        self::assertSame($common, array_map($this->reference(...), \array_slice($boards, 0, 4)));
        self::assertSame(100, $boards[4]);

        $tasks = $container->getDefinition(Tasks::class)->getArguments();
        self::assertSame($common, array_map($this->reference(...), \array_slice($tasks, 0, 4)));
        self::assertSame(1_000, $tasks[4]);

        $details = $container->getDefinition(TaskDetails::class)->getArguments();
        self::assertSame([TaskRepositoryInterface::class, TeamPolicyInterface::class, 'phil_tasks.clock'], array_map($this->reference(...), \array_slice($details, 0, 3)));
        self::assertSame([], $details[3]);

        self::assertSame([TaskRepositoryInterface::class, TeamPolicyInterface::class], array_map($this->reference(...), $container->getDefinition(TaskViews::class)->getArguments()));
        self::assertSame([TaskRepositoryInterface::class, 'phil_tasks.clock'], array_map($this->reference(...), $container->getDefinition(TaskMaintenance::class)->getArguments()));

        foreach ([Boards::class, Tasks::class] as $service) {
            $events = $container->getDefinition($service)->getArgument(3);
            self::assertInstanceOf(Reference::class, $events);
            self::assertSame(ContainerInterface::NULL_ON_INVALID_REFERENCE, $events->getInvalidBehavior());
        }

        foreach ([Boards::class, Tasks::class, TaskDetails::class, TaskViews::class, TaskMaintenance::class] as $service) {
            self::assertTrue($container->getDefinition($service)->isPublic());
        }

        foreach ([TaskRepositoryInterface::class, TeamPolicyInterface::class] as $alias) {
            self::assertTrue($container->getAlias($alias)->isPublic());
        }

        self::assertSame(Clock::class, $container->getDefinition('phil_tasks.clock')->getClass());
        self::assertSame([Clock::class, 'get'], $container->getDefinition('phil_tasks.clock')->getFactory());
    }

    public function testThePrivacyPartIsRegisteredWithItsTags(): void
    {
        $privacy = $this->load([])->getDefinition(TasksPrivacy::class);

        self::assertEquals([new Reference(TaskMaintenance::class)], $privacy->getArguments());
        self::assertSame(['phil_privacy.exporter' => [[]], 'phil_privacy.eraser' => [[]]], $privacy->getTags());
    }

    public function testTheMemoryStoreAndAnotherConnection(): void
    {
        $memory = $this->load([['store' => 'memory']]);

        self::assertSame(InMemoryTaskRepository::class, (string) $memory->getAlias(TaskRepositoryInterface::class));
        self::assertSame([['method' => 'reset']], $memory->getDefinition(InMemoryTaskRepository::class)->getTag('kernel.reset'));
        self::assertFalse($memory->has(TaskSchemaListener::class));
        self::assertFalse($memory->has(DbalTaskRepository::class));

        $other = $this->load([['connection' => 'work']]);

        self::assertSame(['doctrine.dbal.work_connection'], array_map($this->reference(...), $other->getDefinition(DbalTaskRepository::class)->getArguments()));
        self::assertSame([['event' => 'postGenerateSchema', 'connection' => 'work']], $other->getDefinition(TaskSchemaListener::class)->getTag('doctrine.event_listener'));
        self::assertSame(DbalTaskRepository::class, (string) $this->load([['store' => 'doctrine']])->getAlias(TaskRepositoryInterface::class));
    }

    public function testTheOtherOptions(): void
    {
        $container = $this->load([['policy' => 'app.team_policy', 'target_types' => ['room', 'event.session'], 'max_boards_per_team' => 7, 'max_tasks_per_board' => 70]]);

        self::assertSame('app.team_policy', (string) $container->getAlias(TeamPolicyInterface::class));
        self::assertFalse($container->has(OpenTeamPolicy::class));
        self::assertSame(['room', 'event.session'], $container->getDefinition(TaskDetails::class)->getArgument(3));
        self::assertSame(7, $container->getDefinition(Boards::class)->getArgument(4));
        self::assertSame(70, $container->getDefinition(Tasks::class)->getArgument(4));
    }

    public function testTheBounds(): void
    {
        self::assertSame(1, $this->load([['max_boards_per_team' => 1]])->getDefinition(Boards::class)->getArgument(4));
        self::assertSame(1_000, $this->load([['max_boards_per_team' => 1_000]])->getDefinition(Boards::class)->getArgument(4));
        self::assertSame(1, $this->load([['max_tasks_per_board' => 1]])->getDefinition(Tasks::class)->getArgument(4));
        self::assertSame(10_000, $this->load([['max_tasks_per_board' => 10_000]])->getDefinition(Tasks::class)->getArgument(4));
    }

    /**
     * @return iterable<string, array{array<string, mixed>}>
     */
    public static function invalid(): iterable
    {
        yield 'an unknown store' => [['store' => 'redis']];
        yield 'an empty connection' => [['connection' => '']];
        yield 'a type with a capital' => [['target_types' => ['Room']]];
        yield 'a type that is not a text' => [['target_types' => [7]]];
        yield 'a type too long' => [['target_types' => ['a'.str_repeat('b', 64)]]];
        yield 'a type on two lines' => [['target_types' => ["room\n"]]];
        yield 'no board' => [['max_boards_per_team' => 0]];
        yield 'too many boards' => [['max_boards_per_team' => 1_001]];
        yield 'no task' => [['max_tasks_per_board' => 0]];
        yield 'too many tasks' => [['max_tasks_per_board' => 10_001]];
    }

    /**
     * @param array<string, mixed> $config
     */
    #[DataProvider('invalid')]
    public function testAnInvalidConfiguration(array $config): void
    {
        $this->expectException(InvalidConfigurationException::class);
        $this->load([$config]);
    }

    public function testATypeOfSixtyFourCharacters(): void
    {
        $type = 'a'.str_repeat('b', 63);

        self::assertSame([$type], $this->load([['target_types' => [$type]]])->getDefinition(TaskDetails::class)->getArgument(3));
    }

    /**
     * @param list<array<string, mixed>> $configs
     */
    private function load(array $configs): ContainerBuilder
    {
        $container = new ContainerBuilder();
        $this->extension()->load($configs, $container);

        return $container;
    }

    private function extension(): ExtensionInterface
    {
        $extension = new PhilTasksBundle()->getContainerExtension();
        self::assertInstanceOf(ExtensionInterface::class, $extension);

        return $extension;
    }

    private function reference(mixed $value): string
    {
        self::assertInstanceOf(Reference::class, $value);

        return (string) $value;
    }
}
