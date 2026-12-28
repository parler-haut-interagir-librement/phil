<?php

declare(strict_types=1);

namespace Phil\RoadmapBundle;

use Override;
use Phil\IdeasBundle\Application\Contract\IdeasPolicyInterface;
use Phil\IdeasBundle\Application\Statuses;
use Phil\IdeasBundle\Domain\Contract\IdeaRepositoryInterface;
use Phil\IdeasBundle\Domain\Event\IdeaDeleted;
use Phil\IdeasBundle\Domain\Event\IdeaMerged;
use Phil\IdeasBundle\Domain\Event\IdeaSupported;
use Phil\IdeasBundle\Domain\Event\SupportWithdrawn;
use Phil\NotificationsBundle\Application\Notifications;
use Phil\PrivacyBundle\Application\Contract\PersonalDataEraser;
use Phil\RoadmapBundle\Application\Contract\RoadmapPolicyInterface;
use Phil\RoadmapBundle\Application\IdeaStatusSync;
use Phil\RoadmapBundle\Application\Links;
use Phil\RoadmapBundle\Application\Roadmap;
use Phil\RoadmapBundle\Application\RoadmapDesk;
use Phil\RoadmapBundle\Application\RoadmapMaintenance;
use Phil\RoadmapBundle\Application\RoadmapPages;
use Phil\RoadmapBundle\Domain\Contract\RoadmapRepositoryInterface;
use Phil\RoadmapBundle\Domain\Event\IdeaLinked;
use Phil\RoadmapBundle\Domain\Event\ItemDropped;
use Phil\RoadmapBundle\Domain\Event\ItemMoved;
use Phil\RoadmapBundle\Domain\Event\ItemShipped;
use Phil\RoadmapBundle\Infrastructure\Doctrine\BinaryKeysListener;
use Phil\RoadmapBundle\Infrastructure\Doctrine\DoctrineRoadmapRepository;
use Phil\RoadmapBundle\Infrastructure\Listener\IdeaEventsListener;
use Phil\RoadmapBundle\Infrastructure\Memory\InMemoryRoadmapRepository;
use Phil\RoadmapBundle\Infrastructure\Policy\ConfiguredRoadmapPolicy;
use Phil\RoadmapBundle\Integration\Notifications\NotifyIdeaAuthors;
use Phil\RoadmapBundle\Integration\Notifications\RoadmapItemSubjects;
use Phil\RoadmapBundle\Integration\Privacy\RoadmapPrivacy;
use Symfony\Component\Clock\Clock;
use Symfony\Component\Config\Definition\Configurator\DefinitionConfigurator;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\DependencyInjection\Kernel\AbstractBundle;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;
use Symfony\Component\DependencyInjection\Reference;

/**
 * A public roadmap over phil/ideas-bundle: items in the columns "now", "next" and "later", each ordered by the
 * supports of the ideas linked to it, shipped in a release with the address of its notes or dropped with a reason; the
 * counts follow the events of the idea box, the statuses of the ideas may follow the roadmap, and the authors of the
 * linked ideas are told where the item stands through phil/notifications-bundle.
 *
 * ```yaml
 * phil_roadmap:
 *     editors: [product-team]
 *     sync_idea_statuses: true
 * ```
 */
final class PhilRoadmapBundle extends AbstractBundle
{
    public const string SUBJECT_RESOLVER_TAG = 'phil_notifications.subject_resolver';

    public const string ERASER_TAG = 'phil_privacy.eraser';

    #[Override]
    protected string $extensionAlias = 'phil_roadmap';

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
                    ->info('Where the items are kept: "doctrine", or "memory" for tests.')
                    ->values(['doctrine', 'memory'])
                    ->defaultValue('doctrine')
                ->end()
                ->scalarNode('entity_manager')
                    ->info('The Doctrine entity manager of the tables.')
                    ->cannotBeEmpty()
                    ->defaultValue('default')
                ->end()
                ->scalarNode('policy')
                    ->info('The service, a RoadmapPolicyInterface, that decides who edits a roadmap; when null, the editors below.')
                    ->defaultNull()
                ->end()
                ->arrayNode('editors')
                    ->info('The members who edit every roadmap when no policy is named.')
                    ->scalarPrototype()->cannotBeEmpty()->end()
                ->end()
                ->arrayNode('board_editors')
                    ->info('The members who edit a roadmap, by board key, when no policy is named.')
                    ->useAttributeAsKey('board')
                    ->normalizeKeys(false)
                    ->arrayPrototype()
                        ->scalarPrototype()->cannotBeEmpty()->end()
                    ->end()
                ->end()
                ->booleanNode('sync_idea_statuses')
                    ->info('Gives the linked ideas the status of their item: in progress for "now", planned for "next" and "later", done once shipped. The editor must moderate the ideas.')
                    ->defaultFalse()
                ->end()
                ->booleanNode('listen_to_ideas')
                    ->info('Counts an item again when the supports of its ideas change, and follows their merges and deletions.')
                    ->defaultTrue()
                ->end()
                ->scalarNode('stand_in')
                    ->info('The member the items and links of an erased account are given to.')
                    ->cannotBeEmpty()
                    ->defaultValue(RoadmapMaintenance::STAND_IN)
                ->end()
                ->arrayNode('notifications')
                    ->info('Tells the authors of the linked ideas where the item stands, through phil/notifications-bundle when it is registered.')
                    ->addDefaultsIfNotSet()
                    ->children()
                        ->booleanNode('enabled')
                            ->info('Notifies an idea put on the roadmap, and the item moved, shipped or dropped.')
                            ->defaultTrue()
                        ->end()
                        ->scalarNode('item_route')
                            ->info("The route of an item's page, given its id, for the link of the notifications; none by default.")
                            ->defaultNull()
                        ->end()
                    ->end()
                ->end()
            ->end();
    }

    #[Override]
    public function prependExtension(ContainerConfigurator $container, ContainerBuilder $builder): void
    {
        if ($builder->hasExtension('doctrine')) {
            $mappings = ['mappings' => ['PhilRoadmapBundle' => [
                'type' => 'attribute',
                'is_bundle' => false,
                'dir' => __DIR__.'/Domain/Model',
                'prefix' => 'Phil\RoadmapBundle\Domain\Model',
            ]]];
            $manager = array_last(array_column($builder->getExtensionConfig($this->extensionAlias), 'entity_manager'));

            $container->extension('doctrine', ['orm' => \is_string($manager) && 'default' !== $manager ? ['entity_managers' => [$manager => $mappings]] : $mappings]);
        }

        if ($builder->hasExtension('phil_notifications') && class_exists(Notifications::class)) {
            $container->extension('phil_notifications', ['types' => NotifyIdeaAuthors::types()]);
        }
    }

    /**
     * @param array<array-key, mixed> $config the configuration, processed by the tree above
     */
    #[Override]
    public function loadExtension(array $config, ContainerConfigurator $container, ContainerBuilder $builder): void
    {
        /** @var array{enabled: bool, store: string, entity_manager: string, policy: ?string, editors: list<string>, board_editors: array<string, list<string>>, sync_idea_statuses: bool, listen_to_ideas: bool, stand_in: string, notifications: array{enabled: bool, item_route: ?string}} $config */
        $builder->setParameter('phil_roadmap.enabled', $config['enabled']);

        $services = $container->services();
        // The tables stay mapped when the bundle is off or keeps its rows in memory: a migration written then would
        // take the collation of the keys back.
        $services->set(BinaryKeysListener::class)->tag('doctrine.event_listener', ['event' => 'loadClassMetadata']);

        if (!$config['enabled']) {
            return;
        }

        if ('memory' === $config['store']) {
            $services->set(InMemoryRoadmapRepository::class);
            $services->alias(RoadmapRepositoryInterface::class, InMemoryRoadmapRepository::class)->public();
        } else {
            $services->set(DoctrineRoadmapRepository::class)->args([new Reference(\sprintf('doctrine.orm.%s_entity_manager', $config['entity_manager']))]);
            $services->alias(RoadmapRepositoryInterface::class, DoctrineRoadmapRepository::class)->public();
        }

        if (null === $config['policy']) {
            $services->set(ConfiguredRoadmapPolicy::class)->args([$config['editors'], $config['board_editors']]);
            $services->alias(RoadmapPolicyInterface::class, ConfiguredRoadmapPolicy::class)->public();
        } else {
            $services->alias(RoadmapPolicyInterface::class, $config['policy'])->public();
        }

        $sync = null;

        if ($config['sync_idea_statuses']) {
            $services->set(IdeaStatusSync::class)->args([new Reference(Statuses::class), new Reference(IdeasPolicyInterface::class)]);
            $sync = new Reference(IdeaStatusSync::class);
        }

        $desk = new Reference(RoadmapDesk::class);
        $clock = new Reference('phil_roadmap.clock');
        $events = new Reference('event_dispatcher', ContainerInterface::NULL_ON_INVALID_REFERENCE);

        $services->set('phil_roadmap.clock', Clock::class)->factory(Clock::get(...));
        $services->set(RoadmapDesk::class)->args([
            new Reference(RoadmapRepositoryInterface::class),
            new Reference(RoadmapPolicyInterface::class),
            new Reference(IdeaRepositoryInterface::class),
            $sync,
        ]);
        $services->set(Roadmap::class)->args([$desk, $clock, $events])->public();
        $services->set(Links::class)->args([$desk, $clock, $events])->public();
        $services->set(RoadmapPages::class)->args([$desk])->public();
        $services->set(RoadmapMaintenance::class)->args([$desk, $config['stand_in']])->public();

        if (interface_exists(PersonalDataEraser::class)) {
            $services->set(RoadmapPrivacy::class)->args([new Reference(RoadmapMaintenance::class)])->tag(self::ERASER_TAG);
        }

        if ($config['listen_to_ideas']) {
            $services->set(IdeaEventsListener::class)
                ->args([new Reference(Links::class)])
                ->tag('kernel.event_listener', ['event' => IdeaSupported::class, 'method' => 'onSupport'])
                ->tag('kernel.event_listener', ['event' => SupportWithdrawn::class, 'method' => 'onSupport'])
                ->tag('kernel.event_listener', ['event' => IdeaMerged::class, 'method' => 'onMerge'])
                ->tag('kernel.event_listener', ['event' => IdeaDeleted::class, 'method' => 'onDelete']);
        }

        $bundles = $builder->hasParameter('kernel.bundles') ? $builder->getParameter('kernel.bundles') : [];

        if ($config['notifications']['enabled'] && class_exists(Notifications::class) && \is_array($bundles) && \array_key_exists('PhilNotificationsBundle', $bundles)) {
            $services->set(NotifyIdeaAuthors::class)
                ->args([$desk, new Reference(Notifications::class)])
                ->tag('kernel.event_listener', ['event' => IdeaLinked::class, 'method' => 'onLinked'])
                ->tag('kernel.event_listener', ['event' => ItemMoved::class, 'method' => 'onMoved'])
                ->tag('kernel.event_listener', ['event' => ItemShipped::class, 'method' => 'onShipped'])
                ->tag('kernel.event_listener', ['event' => ItemDropped::class, 'method' => 'onDropped']);
            $services->set(RoadmapItemSubjects::class)
                ->args([
                    new Reference(RoadmapRepositoryInterface::class),
                    new Reference('router', ContainerInterface::NULL_ON_INVALID_REFERENCE),
                    $config['notifications']['item_route'],
                ])
                ->tag(self::SUBJECT_RESOLVER_TAG);
        }
    }
}
