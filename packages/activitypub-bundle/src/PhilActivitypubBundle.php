<?php

declare(strict_types=1);

namespace Phil\ActivitypubBundle;

use LogicException;
use Override;
use Phil\ActivitypubBundle\Application\ActorFinder;
use Phil\ActivitypubBundle\Application\Contract\DeliveryQueue;
use Phil\ActivitypubBundle\Application\Contract\LocalActors;
use Phil\ActivitypubBundle\Application\Contract\RemoteActors;
use Phil\ActivitypubBundle\Application\Contract\RemoteWebFinger;
use Phil\ActivitypubBundle\Application\Contract\Transport;
use Phil\ActivitypubBundle\Application\Delivery\CurrentTexts;
use Phil\ActivitypubBundle\Application\Delivery\Deliverer;
use Phil\ActivitypubBundle\Application\Delivery\ServerWatch;
use Phil\ActivitypubBundle\Application\Departure;
use Phil\ActivitypubBundle\Application\Event\ActivityReceived;
use Phil\ActivitypubBundle\Application\Followers;
use Phil\ActivitypubBundle\Application\Follows;
use Phil\ActivitypubBundle\Application\GroupRelay;
use Phil\ActivitypubBundle\Application\Inbox;
use Phil\ActivitypubBundle\Application\InstancePolicy;
use Phil\ActivitypubBundle\Application\Keys\KeyRing;
use Phil\ActivitypubBundle\Application\Keys\KeyRotation;
use Phil\ActivitypubBundle\Application\Outbox;
use Phil\ActivitypubBundle\Application\Publisher;
use Phil\ActivitypubBundle\Application\Replies;
use Phil\ActivitypubBundle\Application\ShareLink;
use Phil\ActivitypubBundle\Application\Signature\DoubleKnock;
use Phil\ActivitypubBundle\Application\Signature\FetchSigner;
use Phil\ActivitypubBundle\Application\Signature\HttpSignatureVerifier;
use Phil\ActivitypubBundle\Application\Signature\HttpSigner;
use Phil\ActivitypubBundle\Application\Signature\MessageSigner;
use Phil\ActivitypubBundle\Application\Votes;
use Phil\ActivitypubBundle\Application\WebFinger;
use Phil\ActivitypubBundle\Domain\Contract\ActorKeyStore;
use Phil\ActivitypubBundle\Domain\Contract\FollowerStore;
use Phil\ActivitypubBundle\Domain\Contract\FollowingStore;
use Phil\ActivitypubBundle\Domain\Contract\FollowRequestStore;
use Phil\ActivitypubBundle\Domain\Contract\ObjectStore;
use Phil\ActivitypubBundle\Domain\Contract\SeenSignatureStore;
use Phil\ActivitypubBundle\Domain\Contract\ServerFailureStore;
use Phil\ActivitypubBundle\Domain\Contract\SignatureVersionStore;
use Phil\ActivitypubBundle\Infrastructure\Console\RotateKeyCommand;
use Phil\ActivitypubBundle\Infrastructure\Delivery\ImmediateDeliveryQueue;
use Phil\ActivitypubBundle\Infrastructure\DependencyInjection\SharePagePass;
use Phil\ActivitypubBundle\Infrastructure\Doctrine\DbalActorKeyStore;
use Phil\ActivitypubBundle\Infrastructure\Doctrine\DbalFollowerStore;
use Phil\ActivitypubBundle\Infrastructure\Doctrine\DbalFollowingStore;
use Phil\ActivitypubBundle\Infrastructure\Doctrine\DbalFollowRequestStore;
use Phil\ActivitypubBundle\Infrastructure\Doctrine\DbalObjectStore;
use Phil\ActivitypubBundle\Infrastructure\Doctrine\DbalSeenSignatureStore;
use Phil\ActivitypubBundle\Infrastructure\Doctrine\DbalServerFailureStore;
use Phil\ActivitypubBundle\Infrastructure\Doctrine\DbalSignatureVersionStore;
use Phil\ActivitypubBundle\Infrastructure\Doctrine\FederationSchemaListener;
use Phil\ActivitypubBundle\Infrastructure\Doctrine\KeySeal;
use Phil\ActivitypubBundle\Infrastructure\Http\ActorController;
use Phil\ActivitypubBundle\Infrastructure\Http\FollowersController;
use Phil\ActivitypubBundle\Infrastructure\Http\InboxController;
use Phil\ActivitypubBundle\Infrastructure\Http\LocalhostHttp;
use Phil\ActivitypubBundle\Infrastructure\Http\ObjectController;
use Phil\ActivitypubBundle\Infrastructure\Http\OutboxController;
use Phil\ActivitypubBundle\Infrastructure\Http\SafeHttpDocuments;
use Phil\ActivitypubBundle\Infrastructure\Http\SafeHttpRemoteActors;
use Phil\ActivitypubBundle\Infrastructure\Http\SafeHttpTransport;
use Phil\ActivitypubBundle\Infrastructure\Http\SafeHttpWebFinger;
use Phil\ActivitypubBundle\Infrastructure\Http\ShareController;
use Phil\ActivitypubBundle\Infrastructure\Http\WebFingerController;
use Phil\ActivitypubBundle\Infrastructure\Memory\InMemoryActorKeyStore;
use Phil\ActivitypubBundle\Infrastructure\Memory\InMemoryDeliveryQueue;
use Phil\ActivitypubBundle\Infrastructure\Memory\InMemoryFollowerStore;
use Phil\ActivitypubBundle\Infrastructure\Memory\InMemoryFollowingStore;
use Phil\ActivitypubBundle\Infrastructure\Memory\InMemoryFollowRequestStore;
use Phil\ActivitypubBundle\Infrastructure\Memory\InMemoryObjectStore;
use Phil\ActivitypubBundle\Infrastructure\Memory\InMemorySeenSignatureStore;
use Phil\ActivitypubBundle\Infrastructure\Memory\InMemoryServerFailureStore;
use Phil\ActivitypubBundle\Infrastructure\Memory\InMemorySignatureVersionStore;
use Phil\ActivitypubBundle\Infrastructure\Messenger\DeliverActivityHandler;
use Phil\ActivitypubBundle\Infrastructure\Messenger\MessengerDeliveryQueue;
use Phil\ActivitypubBundle\Infrastructure\Publishing\AnnouncePages;
use Phil\ActivitypubBundle\Infrastructure\Publishing\LinkPageNotes;
use Phil\Publishing\PagePublished;
use Phil\Publishing\PageRetired;
use Phil\SafeHttp\Limits;
use Phil\SafeHttp\SafeHttpClient;
use Psr\Clock\ClockInterface;
use Symfony\Component\Config\Definition\Configurator\DefinitionConfigurator;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\DependencyInjection\Kernel\AbstractBundle;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;
use Symfony\Component\DependencyInjection\Loader\Configurator\ServicesConfigurator;
use Symfony\Component\DependencyInjection\Reference;
use Symfony\Component\HttpClient\HttpClient;
use Symfony\Contracts\HttpClient\HttpClientInterface;
use Symfony\Contracts\Service\ResetInterface;

/**
 * Federates the actors of the site with the Fediverse: WebFinger, actor documents, inboxes whose HTTP signatures are
 * checked, follows accepted, and signed deliveries to the followers. The application says which actors exist through
 * its `LocalActors` service; without one, the bundle registers nothing.
 *
 * ```yaml
 * phil_activitypub:
 *     hosts: [example.com]
 *     local_actors: App\Federation\Actors
 *     blocked_instances: [spam.example]
 * ```
 *
 * @phpstan-type Config array{enabled: bool, hosts: list<string>, local_actors: ?string, store: string, connection: string, follower_store: ?string, key_secret: ?string, delivery: string, delivery_transport: ?string, dead_after_days: int, fetch_actor: ?string, federate_votes: bool, pages: array{actor: ?string, notes: ?string}, share: array{enabled: bool, layout: string}, blocked_instances: list<string>, allowed_instances: list<string>, signature_max_skew: int, user_agent: string, timeout: float, max_bytes: int}
 */
final class PhilActivitypubBundle extends AbstractBundle
{
    #[Override]
    protected string $extensionAlias = 'phil_activitypub';

    #[Override]
    public function build(ContainerBuilder $container): void
    {
        parent::build($container);
        $container->addCompilerPass(new SharePagePass());
    }

    #[Override]
    public function configure(DefinitionConfigurator $definition): void
    {
        $domain = InstancePolicy::domain(...);
        $definition->rootNode()
            ->children()
                ->booleanNode('enabled')
                    ->info("Registers the bundle's services.")
                    ->defaultTrue()
                ->end()
                ->arrayNode('hosts')
                    ->info('The hosts of the handles of the site, name@host; WebFinger answers for these only.')
                    ->scalarPrototype()->cannotBeEmpty()->end()
                    ->defaultValue([])
                ->end()
                ->scalarNode('local_actors')
                    ->info('The service, written by the application, that returns the actors of the site; none leaves the bundle idle.')
                    ->defaultNull()
                ->end()
                ->enumNode('store')
                    ->info('Where the bundle keeps its data: "memory", which forgets it, or "doctrine".')
                    ->values(['memory', 'doctrine'])
                    ->defaultValue('memory')
                ->end()
                ->scalarNode('connection')
                    ->info('The Doctrine DBAL connection of the "doctrine" store.')
                    ->cannotBeEmpty()
                    ->defaultValue('default')
                ->end()
                ->scalarNode('follower_store')
                    ->info('Where the followers are kept, when not with the rest: "memory", or the id of a FollowerStore service.')
                    ->defaultNull()
                    ->validate()
                        ->ifTrue(static fn (mixed $store): bool => '' === $store)
                        ->thenInvalid('Name a store, or leave the option null.')
                    ->end()
                ->end()
                ->scalarNode('key_secret')
                    ->info('32 bytes in base64 that seal the private keys of the KeyRing in the "doctrine" store; keep it out of the repository.')
                    ->defaultNull()
                ->end()
                ->enumNode('delivery')
                    ->info('How the activities leave: "immediate", within the request, "messenger", by the transport of delivery_transport, or "memory", kept for tests.')
                    ->values(['immediate', 'messenger', 'memory'])
                    ->defaultValue('immediate')
                ->end()
                ->scalarNode('delivery_transport')
                    ->info('The asynchronous Messenger transport of the "messenger" delivery, best one of its own.')
                    ->defaultNull()
                ->end()
                ->integerNode('dead_after_days')
                    ->info('After how many days of silence a server receives one try a day only, with the "messenger" delivery.')
                    ->min(1)
                    ->max(365)
                    ->defaultValue(7)
                ->end()
                ->scalarNode('fetch_actor')
                    ->info('The user name of the actor that signs the reading of other servers, for those that answer nobody else.')
                    ->defaultNull()
                ->end()
                ->booleanNode('federate_votes')
                    ->info('Whether Votes sends the votes of the members: any server that receives one reads who voted.')
                    ->defaultFalse()
                ->end()
                ->arrayNode('pages')
                    ->info('Announces the pages that phil/publishing says went online.')
                    ->addDefaultsIfNotSet()
                    ->children()
                        ->scalarNode('actor')
                            ->info('The user name of the actor that announces them; none announces nothing.')
                            ->defaultNull()
                        ->end()
                        ->scalarNode('notes')
                            ->info('The PageNotes service that writes the announcement; none announces the address alone.')
                            ->defaultNull()
                        ->end()
                    ->end()
                ->end()
                ->arrayNode('share')
                    ->info('The page that shares an address of the site from the server of the reader; needs Twig, the translator, Twig Component and the bundle of the kit.')
                    ->canBeEnabled()
                    ->children()
                        ->scalarNode('layout')
                            ->info('The Twig template the page extends, with the blocks "title" and "content".')
                            ->cannotBeEmpty()
                            ->defaultValue(ShareController::LAYOUT)
                        ->end()
                    ->end()
                ->end()
                ->arrayNode('blocked_instances')
                    ->info('The servers whose activities are refused, subdomains included.')
                    ->scalarPrototype()->cannotBeEmpty()->validate()->always($domain)->end()->end()
                    ->defaultValue([])
                ->end()
                ->arrayNode('allowed_instances')
                    ->info('When set, the only servers federated with, subdomains included.')
                    ->scalarPrototype()->cannotBeEmpty()->validate()->always($domain)->end()->end()
                    ->defaultValue([])
                ->end()
                ->integerNode('signature_max_skew')
                    ->info('How many seconds the date of a signed request may stray from the clock.')
                    ->min(30)
                    ->max(3600)
                    ->defaultValue(300)
                ->end()
                ->scalarNode('user_agent')
                    ->info('The User-Agent of the requests to other servers.')
                    ->cannotBeEmpty()
                    ->defaultValue('PhilActivitypub/0.1')
                ->end()
                ->floatNode('timeout')
                    ->info('How many seconds another server may stay silent; a whole request lasts twice that at most.')
                    ->min(0.1)
                    ->max(Limits::MAX_TIMEOUT)
                    ->defaultValue(5.0)
                ->end()
                ->integerNode('max_bytes')
                    ->info('How many bytes of a document of another server are read, at most.')
                    ->min(Limits::MIN_BYTES)
                    ->max(Limits::MAX_BYTES)
                    ->defaultValue(1_048_576)
                ->end()
            ->end()
            ->validate()
                ->ifTrue(static fn (mixed $config): bool => \is_array($config) && 'messenger' === ($config['delivery'] ?? null) && \in_array($config['delivery_transport'] ?? null, [null, ''], true))
                ->thenInvalid('The "messenger" delivery needs the name of an asynchronous transport in "delivery_transport".')
            ->end();
    }

    /**
     * @param array<array-key, mixed> $config the configuration, processed by the tree above
     */
    #[Override]
    public function loadExtension(array $config, ContainerConfigurator $container, ContainerBuilder $builder): void
    {
        /** @var Config $config */
        $builder->setParameter('phil_activitypub.enabled', $config['enabled']);

        if (!$config['enabled'] || null === $config['local_actors']) {
            return;
        }

        $hosts = array_values(array_unique($config['hosts']));
        $services = $container->services();
        $services->alias(LocalActors::class, $config['local_actors']);

        $this->registerStores($config, $services);

        $services->set('phil_activitypub.limits', Limits::class)
            ->args([$config['timeout'], 2 * $config['timeout'], $config['max_bytes'], 3, $config['user_agent']]);
        $services->set('phil_activitypub.http_client', SafeHttpClient::class)
            ->args([null, new Reference('phil_activitypub.limits')])
            ->tag('kernel.reset', ['method' => 'reset']);
        $debug = $builder->hasParameter('kernel.debug') && true === $builder->getParameter('kernel.debug');
        $localhost = $debug ? new Reference(LocalhostHttp::class) : null;

        if ($debug) {
            $services->set('phil_activitypub.localhost_client', HttpClientInterface::class)->factory(HttpClient::create(...));
            $services->set(LocalhostHttp::class)->args([new Reference('phil_activitypub.localhost_client'), $config['timeout'], $config['max_bytes']]);
        }

        $signer = null;

        if (null !== $config['fetch_actor']) {
            $signer = new Reference(FetchSigner::class);
            $services->set(FetchSigner::class)
                ->args([new Reference(LocalActors::class), new Reference(DoubleKnock::class), $config['fetch_actor']]);
        }

        $services->set(SafeHttpRemoteActors::class)->args([new Reference('phil_activitypub.http_client'), $signer, $localhost]);
        $services->alias(RemoteActors::class, SafeHttpRemoteActors::class);
        $services->set(SafeHttpTransport::class)->args([new Reference('phil_activitypub.http_client'), $localhost]);
        $services->alias(Transport::class, SafeHttpTransport::class);

        $services->set(HttpSigner::class);
        $services->set(MessageSigner::class);
        $services->set(DoubleKnock::class)
            ->args([new Reference(HttpSigner::class), new Reference(MessageSigner::class), new Reference(SignatureVersionStore::class), new Reference(ClockInterface::class)]);
        $services->set(Deliverer::class)
            ->args([new Reference(LocalActors::class), new Reference(DoubleKnock::class), new Reference(Transport::class)])
            ->public();

        if ('memory' === $config['delivery']) {
            $services->set(InMemoryDeliveryQueue::class)->tag('kernel.reset', ['method' => 'reset']);
            $services->alias(DeliveryQueue::class, InMemoryDeliveryQueue::class)->public();
        } elseif ('messenger' === $config['delivery']) {
            $services->set(ServerWatch::class)->args([new Reference(ServerFailureStore::class), new Reference(ClockInterface::class), $config['dead_after_days']]);
            $services->set(MessengerDeliveryQueue::class)->args([new Reference('messenger.default_bus'), $config['delivery_transport']]);
            $services->alias(DeliveryQueue::class, MessengerDeliveryQueue::class)->public();
            $services->set(DeliverActivityHandler::class)
                ->args([
                    new Reference(Deliverer::class),
                    new Reference(ServerWatch::class),
                    new Reference(InstancePolicy::class),
                    new Reference(MessengerDeliveryQueue::class),
                    new Reference(CurrentTexts::class),
                    new Reference('logger', ContainerInterface::NULL_ON_INVALID_REFERENCE),
                ])
                ->tag('messenger.message_handler');
        } else {
            $services->set(ImmediateDeliveryQueue::class)->args([new Reference(Deliverer::class)]);
            $services->alias(DeliveryQueue::class, ImmediateDeliveryQueue::class)->public();
        }

        $services->set(InstancePolicy::class)
            ->args([array_values(array_unique($config['blocked_instances'])), array_values(array_unique($config['allowed_instances']))]);
        $services->set(HttpSignatureVerifier::class)
            ->args([new Reference(RemoteActors::class), new Reference(SeenSignatureStore::class), new Reference(ClockInterface::class), $config['signature_max_skew']]);
        $services->set(Outbox::class)->args([new Reference(FollowerStore::class), new Reference(DeliveryQueue::class), new Reference(InstancePolicy::class)])->public();
        $services->set(Followers::class)
            ->args([
                new Reference(FollowerStore::class),
                new Reference(FollowRequestStore::class),
                new Reference(Outbox::class),
                new Reference('event_dispatcher'),
                new Reference(ClockInterface::class),
            ])
            ->public();
        $services->set(Follows::class)->args([new Reference(FollowingStore::class), new Reference(Outbox::class)])->public();
        $services->set(Inbox::class)
            ->args([
                new Reference(HttpSignatureVerifier::class),
                new Reference(InstancePolicy::class),
                new Reference(LocalActors::class),
                new Reference(Followers::class),
                new Reference(Follows::class),
                new Reference('event_dispatcher'),
                new Reference(CurrentTexts::class),
            ])
            ->public();
        $services->set(Replies::class)
            ->args([new Reference('event_dispatcher'), new Reference(ClockInterface::class), $hosts])
            ->tag('kernel.event_listener', ['event' => ActivityReceived::class]);
        $services->set(Publisher::class)->args([new Reference(ObjectStore::class), new Reference(Outbox::class), new Reference(ClockInterface::class)])->public();
        $services->set(CurrentTexts::class)->args([new Reference(ObjectStore::class), new Reference(ClockInterface::class), new Reference(LocalActors::class)])->public();
        $services->set(GroupRelay::class)->args([new Reference(Outbox::class), new Reference(CurrentTexts::class)])->public();
        $services->set(Votes::class)->args([new Reference(Outbox::class), $config['federate_votes']])->public();
        $services->set(SafeHttpDocuments::class)->args([new Reference('phil_activitypub.http_client'), $signer, $localhost]);
        $services->set(SafeHttpWebFinger::class)->args([new Reference(SafeHttpDocuments::class), $debug]);
        $services->alias(RemoteWebFinger::class, SafeHttpWebFinger::class);
        $services->set(ActorFinder::class)
            ->args([new Reference(RemoteWebFinger::class), new Reference(RemoteActors::class), new Reference(InstancePolicy::class)])
            ->public();
        $services->set(KeyRing::class)->args([new Reference(ActorKeyStore::class)])->public();
        $services->set(KeyRotation::class)->args([new Reference(KeyRing::class), new Reference(LocalActors::class), new Reference(Outbox::class)])->public();
        $services->set(Departure::class)
            ->args([
                new Reference(FollowerStore::class),
                new Reference(FollowRequestStore::class),
                new Reference(FollowingStore::class),
                new Reference(ObjectStore::class),
                new Reference(ActorKeyStore::class),
                new Reference(Outbox::class),
                new Reference(CurrentTexts::class),
            ])
            ->public();
        $services->set(RotateKeyCommand::class)
            ->args([new Reference(KeyRotation::class)])
            ->tag('console.command', ['command' => 'phil:activitypub:rotate-key', 'description' => 'Replaces the key an actor signs with, and tells the servers of its followers']);
        $services->set(WebFinger::class)->args([new Reference(LocalActors::class), $hosts]);

        $services->set(WebFingerController::class)->args([new Reference(WebFinger::class)])->tag('controller.service_arguments');
        $services->set(ActorController::class)->args([new Reference(LocalActors::class)])->tag('controller.service_arguments');
        $services->set(InboxController::class)
            ->args([new Reference(Inbox::class), new Reference(LocalActors::class), $config['max_bytes']])
            ->tag('controller.service_arguments');
        $services->set(OutboxController::class)->args([new Reference(LocalActors::class), new Reference(ObjectStore::class)])->tag('controller.service_arguments');
        $services->set(ObjectController::class)->args([new Reference(LocalActors::class), new Reference(ObjectStore::class)])->tag('controller.service_arguments');
        $services->set(FollowersController::class)->args([new Reference(LocalActors::class), new Reference(FollowerStore::class)])->tag('controller.service_arguments');

        $this->registerPages($config, $services);
        $this->registerShare($config, $hosts, $services);
    }

    /**
     * @param Config $config
     */
    private function registerStores(array $config, ServicesConfigurator $services): void
    {
        $doctrine = 'doctrine' === $config['store'];
        $stores = $doctrine ? [
            FollowRequestStore::class => DbalFollowRequestStore::class,
            FollowingStore::class => DbalFollowingStore::class,
            ObjectStore::class => DbalObjectStore::class,
            ServerFailureStore::class => DbalServerFailureStore::class,
            ActorKeyStore::class => DbalActorKeyStore::class,
            SignatureVersionStore::class => DbalSignatureVersionStore::class,
            SeenSignatureStore::class => DbalSeenSignatureStore::class,
        ] : [
            FollowRequestStore::class => InMemoryFollowRequestStore::class,
            FollowingStore::class => InMemoryFollowingStore::class,
            ObjectStore::class => InMemoryObjectStore::class,
            ServerFailureStore::class => InMemoryServerFailureStore::class,
            ActorKeyStore::class => InMemoryActorKeyStore::class,
            SignatureVersionStore::class => InMemorySignatureVersionStore::class,
            SeenSignatureStore::class => InMemorySeenSignatureStore::class,
        ];

        if (null === $config['follower_store'] || 'memory' === $config['follower_store']) {
            $stores[FollowerStore::class] = $doctrine && null === $config['follower_store'] ? DbalFollowerStore::class : InMemoryFollowerStore::class;
        } else {
            $services->alias(FollowerStore::class, $config['follower_store'])->public();
        }

        $connection = new Reference(\sprintf('doctrine.dbal.%s_connection', $config['connection']));

        foreach ($stores as $contract => $store) {
            $service = $services->set($store);

            if (DbalActorKeyStore::class === $store) {
                $service->args([$connection, new Reference(KeySeal::class)]);
            } elseif (str_starts_with($store, 'Phil\\ActivitypubBundle\\Infrastructure\\Doctrine\\')) {
                $service->args([$connection]);
            } elseif (is_a($store, ResetInterface::class, true)) {
                $service->tag('kernel.reset', ['method' => 'reset']);
            }

            $services->alias($contract, $store)->public();
        }

        if ($doctrine) {
            $services->set(KeySeal::class)->args([$config['key_secret'] ?? '']);
            $services->set(FederationSchemaListener::class)
                ->args([$connection])
                ->tag('doctrine.event_listener', ['event' => 'postGenerateSchema', 'connection' => $config['connection']]);
        }
    }

    /**
     * @param Config $config
     */
    private function registerPages(array $config, ServicesConfigurator $services): void
    {
        if (null === $config['pages']['actor']) {
            return;
        }

        if (!class_exists(PagePublished::class)) {
            throw new LogicException('"phil_activitypub.pages.actor" listens to the events of phil/publishing: install it, or leave the option out.');
        }

        if (null === $config['pages']['notes']) {
            $services->set(LinkPageNotes::class)->args([new Reference(ClockInterface::class)]);
        }

        $services->set(AnnouncePages::class)
            ->args([
                new Reference(LocalActors::class),
                new Reference(Publisher::class),
                new Reference(ObjectStore::class),
                new Reference($config['pages']['notes'] ?? LinkPageNotes::class),
                $config['pages']['actor'],
                new Reference('logger', ContainerInterface::NULL_ON_INVALID_REFERENCE),
            ])
            ->tag('kernel.event_listener', ['event' => PagePublished::class, 'method' => 'published'])
            ->tag('kernel.event_listener', ['event' => PageRetired::class, 'method' => 'retired']);
    }

    /**
     * @param Config       $config
     * @param list<string> $hosts
     */
    private function registerShare(array $config, array $hosts, ServicesConfigurator $services): void
    {
        if (!$config['share']['enabled']) {
            return;
        }

        $services->set(ShareLink::class)->args([$hosts])->public();
        $services->set(ShareController::class)
            ->args([new Reference(ShareLink::class), new Reference('twig'), $config['share']['layout']])
            ->tag('controller.service_arguments');
    }
}
