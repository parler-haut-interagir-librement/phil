<?php

declare(strict_types=1);

namespace Phil\TasksBundle;

use Doctrine\ORM\Tools\Event\GenerateSchemaEventArgs;
use Override;
use Phil\PrivacyBundle\Application\Contract\PersonalDataEraser;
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
use Symfony\Component\Clock\Clock;
use Symfony\Component\Config\Definition\Configurator\DefinitionConfigurator;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\DependencyInjection\Kernel\AbstractBundle;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;
use Symfony\Component\DependencyInjection\Reference;

/**
 * A team's tasks on kanban boards in a Symfony application: columns in order with their work-in-progress limits and
 * done columns, tasks moved from one to another, shared tasks done when every assignee has finished, checklists,
 * repeats by an RFC 5545 rule, links to any target of the application, and the board, calendar, own-tasks and
 * linked-tasks views of the same tasks.
 *
 * ```yaml
 * phil_tasks:
 *     policy: App\Tasks\TeamPolicy
 *     target_types: [session, room, equipment, supplier]
 *     max_boards_per_team: 100
 *     max_tasks_per_board: 1000
 * ```
 */
final class PhilTasksBundle extends AbstractBundle
{
    /** The tags phil/privacy-bundle gathers its exporters and erasers by. */
    public const string EXPORTER_TAG = 'phil_privacy.exporter';

    public const string ERASER_TAG = 'phil_privacy.eraser';

    #[Override]
    protected string $extensionAlias = 'phil_tasks';

    #[Override]
    public function configure(DefinitionConfigurator $definition): void
    {
        $definition->rootNode()
            ->children()
                ->booleanNode('enabled')
                    ->info("Registers the bundle's services.")
                    ->defaultTrue()
                ->end()
                ->enumNode('store')
                    ->info('Where the boards and tasks are kept: "doctrine", or "memory" for tests.')
                    ->values(['doctrine', 'memory'])
                    ->defaultValue('doctrine')
                ->end()
                ->scalarNode('connection')
                    ->info('The Doctrine DBAL connection of the tables.')
                    ->cannotBeEmpty()
                    ->defaultValue('default')
                ->end()
                ->scalarNode('policy')
                    ->info('The service, a TeamPolicyInterface, that says who belongs to a team and who manages it; when null, every member belongs to every team and manages it.')
                    ->defaultNull()
                ->end()
                ->arrayNode('target_types')
                    ->info('The target types tasks link to; every type when empty.')
                    ->scalarPrototype()
                        ->validate()
                            ->ifTrue(static fn (mixed $type): bool => !\is_string($type) || 1 !== preg_match('/^[a-z][a-z0-9_.-]{0,63}$/D', $type))
                            ->thenInvalid('A target type is 1 to 64 lowercase ASCII letters, digits, ".", "_" or "-", starting with a letter: %s.')
                        ->end()
                    ->end()
                ->end()
                ->integerNode('max_boards_per_team')
                    ->info('The most boards a team keeps, archived ones included.')
                    ->defaultValue(Boards::DEFAULT_MAX_BOARDS)
                    ->min(1)
                    ->max(Boards::MAX_BOARDS)
                ->end()
                ->integerNode('max_tasks_per_board')
                    ->info('The most tasks a board holds, done ones included.')
                    ->defaultValue(Tasks::DEFAULT_MAX_TASKS)
                    ->min(1)
                    ->max(Tasks::MAX_TASKS)
                ->end()
            ->end();
    }

    /**
     * @param array<array-key, mixed> $config the configuration, processed by the tree above
     */
    #[Override]
    public function loadExtension(array $config, ContainerConfigurator $container, ContainerBuilder $builder): void
    {
        /** @var array{enabled: bool, store: string, connection: string, policy: ?string, target_types: list<string>, max_boards_per_team: int, max_tasks_per_board: int} $config */
        $builder->setParameter('phil_tasks.enabled', $config['enabled']);

        if (!$config['enabled']) {
            return;
        }

        $services = $container->services();

        if ('memory' === $config['store']) {
            $services->set(InMemoryTaskRepository::class)->tag('kernel.reset', ['method' => 'reset']);
            $services->alias(TaskRepositoryInterface::class, InMemoryTaskRepository::class)->public();
        } else {
            $connection = new Reference(\sprintf('doctrine.dbal.%s_connection', $config['connection']));
            $services->set(DbalTaskRepository::class)->args([$connection]);
            $services->alias(TaskRepositoryInterface::class, DbalTaskRepository::class)->public();

            if (class_exists(GenerateSchemaEventArgs::class)) {
                $services->set(TaskSchemaListener::class)
                    ->args([$connection])
                    ->tag('doctrine.event_listener', ['event' => 'postGenerateSchema', 'connection' => $config['connection']]);
            }
        }

        if (null === $config['policy']) {
            $services->set(OpenTeamPolicy::class);
            $services->alias(TeamPolicyInterface::class, OpenTeamPolicy::class)->public();
        } else {
            $services->alias(TeamPolicyInterface::class, $config['policy'])->public();
        }

        $repository = new Reference(TaskRepositoryInterface::class);
        $policy = new Reference(TeamPolicyInterface::class);
        $clock = new Reference('phil_tasks.clock');
        $events = new Reference('event_dispatcher', ContainerInterface::NULL_ON_INVALID_REFERENCE);

        $services->set('phil_tasks.clock', Clock::class)->factory(Clock::get(...));
        $services->set(Boards::class)->args([$repository, $policy, $clock, $events, $config['max_boards_per_team']])->public();
        $services->set(Tasks::class)->args([$repository, $policy, $clock, $events, $config['max_tasks_per_board']])->public();
        $services->set(TaskDetails::class)->args([$repository, $policy, $clock, $config['target_types']])->public();
        $services->set(TaskViews::class)->args([$repository, $policy])->public();
        if (interface_exists(PersonalDataEraser::class)) {
            $services->set(TasksPrivacy::class)->args([new Reference(TaskMaintenance::class)])->tag(self::EXPORTER_TAG)->tag(self::ERASER_TAG);
        }

        $services->set(TaskMaintenance::class)->args([$repository, $clock])->public();
    }
}
