<?php

declare(strict_types=1);

namespace Phil\RoadmapBundle\Tests\Unit;

use Phil\IdeasBundle\Application\Contract\IdeasPolicyInterface;
use Phil\IdeasBundle\Application\Statuses;
use Phil\IdeasBundle\Domain\Contract\IdeaRepositoryInterface;
use Phil\IdeasBundle\Domain\Event\IdeaDeleted;
use Phil\IdeasBundle\Domain\Event\IdeaMerged;
use Phil\IdeasBundle\Domain\Event\IdeaSupported;
use Phil\IdeasBundle\Domain\Event\SupportWithdrawn;
use Phil\IdeasBundle\Infrastructure\Memory\InMemoryIdeaRepository;
use Phil\NotificationsBundle\Application\Notifications;
use Phil\NotificationsBundle\PhilNotificationsBundle;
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
use Phil\RoadmapBundle\PhilRoadmapBundle;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Config\Definition\Exception\InvalidConfigurationException;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\DependencyInjection\Extension\ExtensionInterface;
use Symfony\Component\DependencyInjection\Extension\PrependExtensionInterface;
use Symfony\Component\DependencyInjection\Reference;

#[CoversClass(PhilRoadmapBundle::class)]
final class PhilRoadmapBundleTest extends TestCase
{
    public function testTheConfigurationIsEnabledByDefault(): void
    {
        self::assertTrue($this->load([])->getParameter('phil_roadmap.enabled'));
    }

    public function testADisabledBundleRegistersNoService(): void
    {
        $container = $this->load([['enabled' => false]]);

        self::assertFalse($container->getParameter('phil_roadmap.enabled'));
        self::assertFalse($container->has(Roadmap::class));
        self::assertFalse($container->has(RoadmapRepositoryInterface::class));
        // The tables stay mapped: a migration must not take the collation of the keys back.
        self::assertSame(['doctrine.event_listener' => [['event' => 'loadClassMetadata']]], $container->getDefinition(BinaryKeysListener::class)->getTags());
    }

    public function testTheAlias(): void
    {
        self::assertSame('phil_roadmap', $this->extension()->getAlias());
    }

    public function testTheDefaults(): void
    {
        $container = $this->load([]);

        self::assertSame(DoctrineRoadmapRepository::class, (string) $container->getAlias(RoadmapRepositoryInterface::class));
        self::assertSame('doctrine.orm.default_entity_manager', $this->reference($container->getDefinition(DoctrineRoadmapRepository::class)->getArgument(0)));
        self::assertSame(ConfiguredRoadmapPolicy::class, (string) $container->getAlias(RoadmapPolicyInterface::class));
        self::assertSame([[], []], $container->getDefinition(ConfiguredRoadmapPolicy::class)->getArguments());
        self::assertSame([RoadmapRepositoryInterface::class, RoadmapPolicyInterface::class, IdeaRepositoryInterface::class], array_map($this->reference(...), \array_slice($container->getDefinition(RoadmapDesk::class)->getArguments(), 0, 3)));
        self::assertNull($container->getDefinition(RoadmapDesk::class)->getArgument(3));
        self::assertFalse($container->has(IdeaStatusSync::class));
        self::assertSame('deleted-member', $container->getDefinition(RoadmapMaintenance::class)->getArgument(1));
        self::assertSame(RoadmapDesk::class, $this->reference($container->getDefinition(RoadmapMaintenance::class)->getArgument(0)));
        self::assertSame([RoadmapDesk::class], array_map($this->reference(...), $container->getDefinition(RoadmapPages::class)->getArguments()));

        foreach ([Roadmap::class, Links::class] as $service) {
            $arguments = $container->getDefinition($service)->getArguments();
            self::assertSame([RoadmapDesk::class, 'phil_roadmap.clock', 'event_dispatcher'], array_map($this->reference(...), $arguments));
            self::assertInstanceOf(Reference::class, $arguments[2]);
            self::assertSame(ContainerInterface::NULL_ON_INVALID_REFERENCE, $arguments[2]->getInvalidBehavior());
            self::assertTrue($container->getDefinition($service)->isPublic());
        }

        $eraser = $container->getDefinition(RoadmapPrivacy::class);
        self::assertSame([RoadmapMaintenance::class], array_map($this->reference(...), $eraser->getArguments()));
        self::assertSame(['phil_privacy.eraser' => [[]]], $eraser->getTags());

        foreach ([RoadmapPages::class, RoadmapMaintenance::class] as $service) {
            self::assertTrue($container->getDefinition($service)->isPublic());
        }

        foreach ([RoadmapRepositoryInterface::class, RoadmapPolicyInterface::class] as $alias) {
            self::assertTrue($container->getAlias($alias)->isPublic());
        }

        self::assertSame([RoadmapDesk::class => false, 'phil_roadmap.clock' => false], [RoadmapDesk::class => $container->getDefinition(RoadmapDesk::class)->isPublic(), 'phil_roadmap.clock' => $container->getDefinition('phil_roadmap.clock')->isPublic()]);
        self::assertSame([Links::class], array_map($this->reference(...), $container->getDefinition(IdeaEventsListener::class)->getArguments()));
        self::assertSame([
            ['event' => IdeaSupported::class, 'method' => 'onSupport'],
            ['event' => SupportWithdrawn::class, 'method' => 'onSupport'],
            ['event' => IdeaMerged::class, 'method' => 'onMerge'],
            ['event' => IdeaDeleted::class, 'method' => 'onDelete'],
        ], $container->getDefinition(IdeaEventsListener::class)->getTag('kernel.event_listener'));
    }

    public function testTheAuthorsAreToldWhenTheNotificationsAreRegistered(): void
    {
        self::assertFalse($this->load([])->has(NotifyIdeaAuthors::class), 'phil/notifications-bundle is not registered');

        $container = $this->load([], ['PhilNotificationsBundle' => PhilNotificationsBundle::class]);

        $notify = $container->getDefinition(NotifyIdeaAuthors::class);
        self::assertSame([RoadmapDesk::class, Notifications::class], array_map($this->reference(...), $notify->getArguments()));
        self::assertSame([
            ['event' => IdeaLinked::class, 'method' => 'onLinked'],
            ['event' => ItemMoved::class, 'method' => 'onMoved'],
            ['event' => ItemShipped::class, 'method' => 'onShipped'],
            ['event' => ItemDropped::class, 'method' => 'onDropped'],
        ], $notify->getTag('kernel.event_listener'));
        self::assertSame(['kernel.event_listener'], array_keys($notify->getTags()));

        $subjects = $container->getDefinition(RoadmapItemSubjects::class);
        self::assertSame([RoadmapRepositoryInterface::class, 'router'], array_map($this->reference(...), \array_slice($subjects->getArguments(), 0, 2)));
        $router = $subjects->getArgument(1);
        self::assertInstanceOf(Reference::class, $router);
        self::assertSame(ContainerInterface::NULL_ON_INVALID_REFERENCE, $router->getInvalidBehavior());
        self::assertNull($subjects->getArgument(2));
        self::assertSame(['phil_notifications.subject_resolver' => [[]]], $subjects->getTags());
    }

    public function testTheRouteOfAnItemAndTheNotificationsTurnedOff(): void
    {
        $bundles = ['PhilNotificationsBundle' => PhilNotificationsBundle::class];

        self::assertSame('app_roadmap_item', $this->load([['notifications' => ['item_route' => 'app_roadmap_item']]], $bundles)->getDefinition(RoadmapItemSubjects::class)->getArgument(2));

        $container = $this->load([['notifications' => ['enabled' => false]]], $bundles);
        self::assertFalse($container->has(NotifyIdeaAuthors::class));
        self::assertFalse($container->has(RoadmapItemSubjects::class));
    }

    public function testTheTypesAreDeclaredToTheNotifications(): void
    {
        $extension = $this->extension();
        self::assertInstanceOf(PrependExtensionInterface::class, $extension);
        $container = new ContainerBuilder();
        $container->registerExtension($this->namedExtension('phil_notifications'));

        $extension->prepend($container);

        self::assertSame([['types' => NotifyIdeaAuthors::types()]], $container->getExtensionConfig('phil_notifications'));
        self::assertSame([], $container->getExtensionConfig('doctrine'));
    }

    public function testTheMemoryStoreAndAnotherEntityManager(): void
    {
        self::assertSame(DoctrineRoadmapRepository::class, (string) $this->load([['store' => 'doctrine']])->getAlias(RoadmapRepositoryInterface::class));
        self::assertSame(InMemoryRoadmapRepository::class, (string) $this->load([['store' => 'memory']])->getAlias(RoadmapRepositoryInterface::class));
        self::assertSame('doctrine.orm.ideas_entity_manager', $this->reference($this->load([['entity_manager' => 'ideas']])->getDefinition(DoctrineRoadmapRepository::class)->getArgument(0)));
    }

    public function testTheEditors(): void
    {
        $container = $this->load([['editors' => ['ed'], 'board_editors' => ['my-product' => ['pm']]]]);

        self::assertSame([['ed'], ['my-product' => ['pm']]], $container->getDefinition(ConfiguredRoadmapPolicy::class)->getArguments());
    }

    public function testAPolicyService(): void
    {
        $container = $this->load([['policy' => 'app.roadmap_policy']]);

        self::assertSame('app.roadmap_policy', (string) $container->getAlias(RoadmapPolicyInterface::class));
        self::assertFalse($container->has(ConfiguredRoadmapPolicy::class));
    }

    public function testTheStatusesOfTheIdeasFollowWhenAsked(): void
    {
        $container = $this->load([['sync_idea_statuses' => true]]);

        self::assertSame([Statuses::class, IdeasPolicyInterface::class], array_map($this->reference(...), $container->getDefinition(IdeaStatusSync::class)->getArguments()));
        self::assertSame(IdeaStatusSync::class, $this->reference($container->getDefinition(RoadmapDesk::class)->getArgument(3)));
    }

    public function testTheListenerIsLeftOutWhenAsked(): void
    {
        self::assertFalse($this->load([['listen_to_ideas' => false]])->has(IdeaEventsListener::class));
    }

    public function testAnotherStandIn(): void
    {
        self::assertSame('ghost', $this->load([['stand_in' => 'ghost']])->getDefinition(RoadmapMaintenance::class)->getArgument(1));
    }

    public function testAnUnknownStore(): void
    {
        $this->expectException(InvalidConfigurationException::class);
        $this->load([['store' => 'redis']]);
    }

    public function testAnEmptyStandIn(): void
    {
        $this->expectException(InvalidConfigurationException::class);
        $this->load([['stand_in' => '']]);
    }

    public function testTheMappingIsPrependedWhenDoctrineIsThere(): void
    {
        $extension = $this->extension();
        self::assertInstanceOf(PrependExtensionInterface::class, $extension);

        $container = new ContainerBuilder();
        $extension->prepend($container);
        self::assertSame([], $container->getExtensionConfig('doctrine'));

        $container = new ContainerBuilder();
        $container->registerExtension($this->namedExtension('doctrine'));

        $extension->prepend($container);
        self::assertSame([], $container->getExtensionConfig('phil_notifications'));

        self::assertSame([['orm' => ['mappings' => ['PhilRoadmapBundle' => [
            'type' => 'attribute',
            'is_bundle' => false,
            'dir' => \dirname(__DIR__, 2).'/src/Domain/Model',
            'prefix' => 'Phil\RoadmapBundle\Domain\Model',
        ]]]]], $container->getExtensionConfig('doctrine'));
    }

    public function testTheMappingGoesToTheEntityManagerNamed(): void
    {
        $extension = $this->extension();
        self::assertInstanceOf(PrependExtensionInterface::class, $extension);

        foreach ([[['entity_manager' => 'community'], ['store' => 'doctrine']], [['entity_manager' => 'other'], ['entity_manager' => 'community']]] as $configs) {
            $container = new ContainerBuilder();
            $container->registerExtension($this->namedExtension('doctrine'));
            $container->registerExtension($extension);

            foreach ($configs as $config) {
                $container->loadFromExtension('phil_roadmap', $config);
            }

            $extension->prepend($container);

            self::assertSame([['orm' => ['entity_managers' => ['community' => ['mappings' => ['PhilRoadmapBundle' => [
                'type' => 'attribute',
                'is_bundle' => false,
                'dir' => \dirname(__DIR__, 2).'/src/Domain/Model',
                'prefix' => 'Phil\RoadmapBundle\Domain\Model',
            ]]]]]]], $container->getExtensionConfig('doctrine'));
        }
    }

    public function testTheContainerCompilesWithTheMemoryStores(): void
    {
        $container = new ContainerBuilder();
        $container->register(IdeaRepositoryInterface::class, InMemoryIdeaRepository::class);
        $this->extension()->load([['store' => 'memory', 'editors' => ['ed']]], $container);
        $container->compile(true);

        self::assertInstanceOf(Roadmap::class, $container->get(Roadmap::class));
        self::assertInstanceOf(Links::class, $container->get(Links::class));
        self::assertInstanceOf(RoadmapPages::class, $container->get(RoadmapPages::class));
        self::assertInstanceOf(RoadmapMaintenance::class, $container->get(RoadmapMaintenance::class));
        self::assertTrue($container->get(RoadmapPages::class)->edits('ed', 'product'));
    }

    /**
     * @param list<array<string, mixed>> $configs
     * @param array<string, string>      $bundles the bundles registered in the kernel, when the kernel is there
     */
    private function load(array $configs, ?array $bundles = null): ContainerBuilder
    {
        $container = new ContainerBuilder();

        if (null !== $bundles) {
            $container->setParameter('kernel.bundles', $bundles);
        }

        $this->extension()->load($configs, $container);

        return $container;
    }

    private function namedExtension(string $alias): ExtensionInterface
    {
        return new readonly class($alias) implements ExtensionInterface {
            public function __construct(
                private string $alias,
            ) {
            }

            public function load(array $configs, ContainerBuilder $container): void
            {
            }

            public function getNamespace(): string
            {
                return '';
            }

            public function getXsdValidationBasePath(): false
            {
                return false;
            }

            public function getAlias(): string
            {
                return $this->alias;
            }
        };
    }

    private function extension(): ExtensionInterface
    {
        $extension = new PhilRoadmapBundle()->getContainerExtension();
        self::assertInstanceOf(ExtensionInterface::class, $extension);

        return $extension;
    }

    private function reference(mixed $value): string
    {
        self::assertInstanceOf(Reference::class, $value);

        return (string) $value;
    }
}
