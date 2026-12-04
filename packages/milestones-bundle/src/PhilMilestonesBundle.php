<?php

declare(strict_types=1);

namespace Phil\MilestonesBundle;

use Override;
use Phil\Milestones\CounterKind;
use Phil\Milestones\Goal;
use Phil\Milestones\RewardTerm;
use Phil\Milestones\Unlock;
use Phil\Milestones\Visibility;
use Phil\MilestonesBundle\Application\ConfiguredGoalCatalog;
use Phil\MilestonesBundle\Application\Contract\GoalCatalogInterface;
use Phil\MilestonesBundle\Application\GoalDefinition;
use Phil\MilestonesBundle\Application\Message\CountTowardGoal;
use Phil\MilestonesBundle\Application\Message\CountTowardGoalHandler;
use Phil\MilestonesBundle\Application\Milestones;
use Phil\MilestonesBundle\Domain\Contract\GoalStateRepositoryInterface;
use Phil\MilestonesBundle\Infrastructure\Console\AdvanceGoalsCommand;
use Phil\MilestonesBundle\Infrastructure\Console\CloseGoalCommand;
use Phil\MilestonesBundle\Infrastructure\Console\SetCounterCommand;
use Phil\MilestonesBundle\Infrastructure\Console\ShowGoalCommand;
use Phil\MilestonesBundle\Infrastructure\Console\UnlockMilestoneCommand;
use Phil\MilestonesBundle\Infrastructure\Doctrine\DoctrineGoalStateRepository;
use Phil\MilestonesBundle\Infrastructure\EventListener\GoalCounter;
use Phil\MilestonesBundle\Integration\Twig\MilestonesExtension;
use Symfony\Component\Config\Definition\Configurator\DefinitionConfigurator;
use Symfony\Component\Config\Definition\Exception\InvalidConfigurationException;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\DependencyInjection\Kernel\AbstractBundle;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;
use Symfony\Component\DependencyInjection\Reference;
use Symfony\Component\Messenger\MessageBusInterface;
use Twig\Attribute\AsTwigFunction;

/**
 * Goals and their milestones in a Symfony application: the goals from the configuration, their counters and unlocks
 * in Doctrine under each goal's lock, the application's events counted toward them, a Messenger message to count
 * later, console commands, and the progress in Twig.
 *
 * ```yaml
 * phil_milestones:
 *     goals:
 *         members:
 *             counter: people
 *             milestones:
 *                 - { id: first-hundred, threshold: 100, label: 'A hundred members' }
 *                 - { id: bonus-chapter, threshold: 500, unlock: by_administration }
 *             count:
 *                 - { event: App\Event\MemberJoined }
 * ```
 */
final class PhilMilestonesBundle extends AbstractBundle
{
    /** The largest count one wired event gives, either way. */
    public const int MAX_BY = 1_000_000_000;

    /** The commands, each given the service of the goals. */
    private const array COMMANDS = [AdvanceGoalsCommand::class, CloseGoalCommand::class, SetCounterCommand::class, ShowGoalCommand::class, UnlockMilestoneCommand::class];

    #[Override]
    protected string $extensionAlias = 'phil_milestones';

    #[Override]
    public function configure(DefinitionConfigurator $definition): void
    {
        $definition->rootNode()
            ->children()
                ->arrayNode('goals')
                    ->info('The goals, by identifier: a lowercase letter or digit, then up to 63 lowercase letters, digits, "-" or "_".')
                    ->useAttributeAsKey('id')
                    ->normalizeKeys(false)
                    ->arrayPrototype()
                        ->children()
                            ->enumNode('counter')
                                ->info('What the counter counts: "amount" in the smallest unit of a currency, "people", "day" of the goal from its start, or a value "entered" by hand.')
                                ->values(array_map(static fn (CounterKind $kind): string => $kind->value, CounterKind::cases()))
                                ->isRequired()
                            ->end()
                            ->scalarNode('start')
                                ->info('The first instant of a goal that counts days, read in the time zone below; only such a goal takes one.')
                                ->defaultNull()
                            ->end()
                            ->scalarNode('timezone')
                                ->info('The time zone of the start, whose midnights begin the days.')
                                ->defaultValue('UTC')
                                ->cannotBeEmpty()
                            ->end()
                            ->arrayNode('milestones')
                                ->info(\sprintf('The milestones, 1 to %d, in any order: they are sorted by threshold.', Goal::MAX_MILESTONES))
                                ->isRequired()
                                ->requiresAtLeastOneElement()
                                ->arrayPrototype()
                                    ->children()
                                        ->scalarNode('id')->info('The milestone identifier, unique in the goal.')->isRequired()->cannotBeEmpty()->end()
                                        ->integerNode('threshold')->info('The counter value that reaches the milestone, 1 or more.')->isRequired()->min(1)->end()
                                        ->enumNode('unlock')
                                            ->info('"automatic" when the counter reaches it, or "by_administration".')
                                            ->values(array_map(static fn (Unlock $unlock): string => $unlock->value, Unlock::cases()))
                                            ->defaultValue(Unlock::Automatic->value)
                                        ->end()
                                        ->enumNode('visibility')
                                            ->info('"published", or "hidden" until it unlocks.')
                                            ->values(array_map(static fn (Visibility $visibility): string => $visibility->value, Visibility::cases()))
                                            ->defaultValue(Visibility::Published->value)
                                        ->end()
                                        ->enumNode('reward_term')
                                            ->info('Whether its reward is "kept" after the goal closes, or lasts "until_close".')
                                            ->values(array_map(static fn (RewardTerm $term): string => $term->value, RewardTerm::cases()))
                                            ->defaultValue(RewardTerm::Kept->value)
                                        ->end()
                                        ->scalarNode('label')
                                            ->info(\sprintf('The words shown for the milestone, up to %d characters; its identifier when left out.', GoalDefinition::MAX_LABEL_LENGTH))
                                            ->defaultNull()
                                        ->end()
                                    ->end()
                                ->end()
                            ->end()
                            ->arrayNode('count')
                                ->info('The application events that count toward the goal; a goal that counts days takes none.')
                                ->arrayPrototype()
                                    ->children()
                                        ->scalarNode('event')->info('The event class, exactly: a subclass is wired on its own.')->isRequired()->cannotBeEmpty()->end()
                                        ->integerNode('by')
                                            ->info('What each event adds, below 0 to take away, when it does not say through CountsTowardGoalsInterface.')
                                            ->defaultValue(1)
                                            ->min(-self::MAX_BY)
                                            ->max(self::MAX_BY)
                                        ->end()
                                    ->end()
                                ->end()
                            ->end()
                        ->end()
                    ->end()
                ->end()
            ->end();
    }

    #[Override]
    public function prependExtension(ContainerConfigurator $container, ContainerBuilder $builder): void
    {
        if ($builder->hasExtension('doctrine')) {
            $container->extension('doctrine', ['orm' => ['mappings' => ['PhilMilestonesBundle' => [
                'type' => 'attribute',
                'is_bundle' => false,
                'dir' => __DIR__.'/Domain/Model',
                'prefix' => 'Phil\MilestonesBundle\Domain\Model',
            ]]]]);
        }
    }

    /**
     * @param array<array-key, mixed> $config the configuration, processed by the tree above
     */
    #[Override]
    public function loadExtension(array $config, ContainerConfigurator $container, ContainerBuilder $builder): void
    {
        /** @var array{goals: array<string, array{counter: string, start: ?string, timezone: string, milestones: list<array{id: string, threshold: int, unlock: string, visibility: string, reward_term: string, label: ?string}>, count: list<array{event: string, by: int}>}>} $config */
        $goals = [];
        $wiring = [];

        foreach ($config['goals'] as $id => $goal) {
            if ([] !== $goal['count'] && CounterKind::Day->value === $goal['counter']) {
                throw new InvalidConfigurationException(\sprintf('The goal "%s" counts days: no event counts toward it.', $id));
            }

            foreach ($goal['count'] as $wire) {
                /** @var class-string $event */
                $event = ltrim($wire['event'], '\\');
                $wiring[$event][] = ['goal' => $id, 'by' => $wire['by']];
            }

            unset($goal['count']);
            $goals[$id] = $goal;
        }

        // Builds the goals once here, so that a goal defined wrong fails the container's build, not a request.
        new ConfiguredGoalCatalog($goals);

        $services = $container->services();
        $services->set(ConfiguredGoalCatalog::class)->args([$goals]);
        $services->alias(GoalCatalogInterface::class, ConfiguredGoalCatalog::class)->public();

        $services->set(DoctrineGoalStateRepository::class)->args([new Reference('doctrine.dbal.default_connection'), new Reference('clock')]);
        $services->alias(GoalStateRepositoryInterface::class, DoctrineGoalStateRepository::class)->public();

        $services->set(Milestones::class)
            ->args([
                new Reference(GoalCatalogInterface::class),
                new Reference(GoalStateRepositoryInterface::class),
                new Reference('clock'),
                new Reference('event_dispatcher', ContainerInterface::NULL_ON_INVALID_REFERENCE),
            ])
            ->public();

        foreach (self::COMMANDS as $command) {
            $services->set($command)->args([new Reference(Milestones::class)])->tag('console.command');
        }

        if ([] !== $wiring) {
            $counter = $services->set(GoalCounter::class)->args([new Reference(Milestones::class), $wiring]);

            foreach (array_keys($wiring) as $event) {
                $counter->tag('kernel.event_listener', ['event' => $event]);
            }
        }

        if (interface_exists(MessageBusInterface::class)) {
            $services->set(CountTowardGoalHandler::class)
                ->args([new Reference(Milestones::class)])
                ->tag('messenger.message_handler', ['handles' => CountTowardGoal::class]);
        }

        if (class_exists(AsTwigFunction::class)) {
            $services->set(MilestonesExtension::class)
                ->args([new Reference(Milestones::class)])
                ->tag('twig.attribute_extension')
                ->tag('twig.runtime');
        }
    }
}
