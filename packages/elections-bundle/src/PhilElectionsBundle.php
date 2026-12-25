<?php

declare(strict_types=1);

namespace Phil\ElectionsBundle;

use Doctrine\ORM\Tools\Event\GenerateSchemaEventArgs;
use Override;
use Phil\ElectionsBundle\Application\Ballots;
use Phil\ElectionsBundle\Application\Candidacies;
use Phil\ElectionsBundle\Application\Contract\ElectionPolicyInterface;
use Phil\ElectionsBundle\Application\ElectionCycle;
use Phil\ElectionsBundle\Application\ElectionDesk;
use Phil\ElectionsBundle\Application\ElectionMaintenance;
use Phil\ElectionsBundle\Application\ElectionPages;
use Phil\ElectionsBundle\Application\Elections;
use Phil\ElectionsBundle\Domain\Identifier;
use Phil\ElectionsBundle\Domain\Repository\ElectionRepository;
use Phil\ElectionsBundle\Infrastructure\Console\AdvanceCommand;
use Phil\ElectionsBundle\Infrastructure\Doctrine\DbalElectionRepository;
use Phil\ElectionsBundle\Infrastructure\Doctrine\ElectionSchemaListener;
use Phil\ElectionsBundle\Infrastructure\Memory\InMemoryElectionRepository;
use Phil\ElectionsBundle\Infrastructure\Policy\ConfiguredElectionPolicy;
use Phil\ElectionsBundle\Infrastructure\Poll\ElectionPollPolicy;
use Phil\ElectionsBundle\Infrastructure\Privacy\ElectionsPrivacy;
use Phil\PollBundle\Application\Contract\PollPolicy;
use Phil\PollBundle\Application\Polls;
use Phil\PrivacyBundle\Application\Contract\PersonalDataEraser;
use Random\Randomizer;
use Symfony\Component\Clock\Clock;
use Symfony\Component\Config\Definition\Configurator\DefinitionConfigurator;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\DependencyInjection\Kernel\AbstractBundle;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;
use Symfony\Component\DependencyInjection\Reference;

/**
 * Moderator elections over phil/poll-bundle: candidacies submitted while the nominations are open, a questionnaire
 * the candidates answer, a primary that keeps the finalists when many stand, a ballot counted by the single
 * transferable vote over the seats, a count the scrutineers check before they publish it with every round, and a
 * journal of every decision. A candidate neither manages nor scrutinizes the election.
 *
 * ```yaml
 * phil_elections:
 *     managers: [member-1]
 *     scrutineers: [member-2, member-3]
 * ```
 */
final class PhilElectionsBundle extends AbstractBundle
{
    /** The tags phil/privacy-bundle gathers its exporters and erasers by. */
    public const string EXPORTER_TAG = 'phil_privacy.exporter';

    public const string ERASER_TAG = 'phil_privacy.eraser';

    #[Override]
    protected string $extensionAlias = 'phil_elections';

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
                    ->info('Where the elections are kept: "doctrine", or "memory" for tests.')
                    ->values(['doctrine', 'memory'])
                    ->defaultValue('doctrine')
                ->end()
                ->scalarNode('connection')
                    ->info('The Doctrine DBAL connection of the tables.')
                    ->cannotBeEmpty()
                    ->defaultValue('default')
                ->end()
                ->scalarNode('policy')
                    ->info('The service, an ElectionPolicyInterface, that decides who manages, stands, votes and scrutinizes; when null, the members below.')
                    ->defaultNull()
                ->end()
                ->arrayNode('managers')
                    ->info('The members who manage the elections of every scope when no policy is named.')
                    ->scalarPrototype()->cannotBeEmpty()->end()
                ->end()
                ->arrayNode('scope_managers')
                    ->info('The members who manage the elections of a scope, by scope, when no policy is named.')
                    ->useAttributeAsKey('scope')
                    ->arrayPrototype()
                        ->scalarPrototype()->cannotBeEmpty()->end()
                    ->end()
                ->end()
                ->arrayNode('scrutineers')
                    ->info('The members who scrutinize every election when no policy is named; when empty, the managers of its scope do.')
                    ->scalarPrototype()->cannotBeEmpty()->end()
                ->end()
                ->scalarNode('member_kind')
                    ->info('The kind of resource of a member, as phil/poll-bundle names a voter.')
                    ->cannotBeEmpty()
                    ->defaultValue('member')
                ->end()
                ->integerNode('max_candidacies')
                    ->info('The candidacies an election holds at most, standing or not.')
                    ->min(2)
                    ->max(Identifier::MAX_CANDIDACIES)
                    ->defaultValue(Identifier::MAX_CANDIDACIES)
                ->end()
                ->booleanNode('decorate_poll_policy')
                    ->info('Decorates the policy of phil/poll-bundle so that the polls of the elections are managed by their election alone and voted in under the election policy.')
                    ->defaultTrue()
                ->end()
                ->scalarNode('stand_in')
                    ->info('The member the elections and candidacies of an erased account are given to.')
                    ->cannotBeEmpty()
                    ->defaultValue(ElectionMaintenance::STAND_IN)
                ->end()
                ->scalarNode('stand_in_name')
                    ->info('The name an erased candidate is shown under.')
                    ->cannotBeEmpty()
                    ->defaultValue(ElectionMaintenance::STAND_IN_NAME)
                ->end()
            ->end();
    }

    /**
     * @param array<array-key, mixed> $config the configuration, processed by the tree above
     */
    #[Override]
    public function loadExtension(array $config, ContainerConfigurator $container, ContainerBuilder $builder): void
    {
        /** @var array{enabled: bool, store: string, connection: string, policy: ?string, managers: list<string>, scope_managers: array<string, list<string>>, scrutineers: list<string>, member_kind: string, max_candidacies: int, decorate_poll_policy: bool, stand_in: string, stand_in_name: string} $config */
        $builder->setParameter('phil_elections.enabled', $config['enabled']);

        if (!$config['enabled']) {
            return;
        }

        $services = $container->services();

        if ('memory' === $config['store']) {
            $services->set(InMemoryElectionRepository::class)->tag('kernel.reset', ['method' => 'reset']);
            $services->alias(ElectionRepository::class, InMemoryElectionRepository::class)->public();
        } else {
            $connection = new Reference(\sprintf('doctrine.dbal.%s_connection', $config['connection']));
            $services->set(DbalElectionRepository::class)->args([$connection]);
            $services->alias(ElectionRepository::class, DbalElectionRepository::class)->public();

            if (class_exists(GenerateSchemaEventArgs::class)) {
                $services->set(ElectionSchemaListener::class)
                    ->args([$connection])
                    ->tag('doctrine.event_listener', ['event' => 'postGenerateSchema', 'connection' => $config['connection']]);
            }
        }

        if (null === $config['policy']) {
            $services->set(ConfiguredElectionPolicy::class)->args([$config['managers'], $config['scope_managers'], $config['scrutineers']]);
            $services->alias(ElectionPolicyInterface::class, ConfiguredElectionPolicy::class)->public();
        } else {
            $services->alias(ElectionPolicyInterface::class, $config['policy'])->public();
        }

        $desk = new Reference(ElectionDesk::class);
        $polls = new Reference(Polls::class);
        $clock = new Reference('phil_elections.clock');
        $events = new Reference('event_dispatcher', ContainerInterface::NULL_ON_INVALID_REFERENCE);

        $services->set('phil_elections.clock', Clock::class)->factory(Clock::get(...));
        $services->set('phil_elections.randomizer', Randomizer::class);
        $services->set(ElectionDesk::class)->args([new Reference(ElectionRepository::class), new Reference(ElectionPolicyInterface::class), $config['member_kind']]);
        $services->set(Elections::class)->args([$desk, $polls, $clock, $events])->public();
        $services->set(ElectionCycle::class)->args([$desk, $polls, $clock, new Reference('phil_elections.randomizer'), $events])->public();
        $services->set(Candidacies::class)->args([$desk, $clock, $config['max_candidacies'], $events])->public();
        $services->set(Ballots::class)->args([$desk, $polls])->public();
        $services->set(ElectionPages::class)->args([$desk, $polls])->public();
        $services->set(ElectionMaintenance::class)->args([$desk, $config['stand_in'], $config['stand_in_name']])->public();
        $services->set(AdvanceCommand::class)
            ->args([new Reference(ElectionCycle::class)])
            ->tag('console.command', ['command' => AdvanceCommand::NAME, 'description' => AdvanceCommand::DESCRIPTION]);

        if (interface_exists(PersonalDataEraser::class)) {
            $services->set(ElectionsPrivacy::class)->args([new Reference(ElectionMaintenance::class)])->tag(self::EXPORTER_TAG)->tag(self::ERASER_TAG);
        }

        if ($config['decorate_poll_policy']) {
            $services->set(ElectionPollPolicy::class)
                ->decorate(PollPolicy::class, null, 0, ContainerInterface::IGNORE_ON_INVALID_REFERENCE)
                ->args([new Reference('.inner'), $desk]);
        }
    }
}
