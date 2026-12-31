<?php

declare(strict_types=1);

namespace Phil\ActivitypubBundle\Tests\Unit;

use Phil\ActivitypubBundle\Application\ActorFinder;
use Phil\ActivitypubBundle\Application\Contract\DeliveryQueue;
use Phil\ActivitypubBundle\Application\Contract\LocalActors;
use Phil\ActivitypubBundle\Application\Contract\RemoteActors;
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
use Phil\ActivitypubBundle\PhilActivitypubBundle;
use Phil\ActivitypubBundle\Tests\Fixtures\Actors;
use Phil\ActivitypubBundle\Tests\Fixtures\Dispatcher;
use Phil\ActivitypubBundle\Tests\Fixtures\Federation;
use Phil\Publishing\PagePublished;
use Phil\Publishing\PageRetired;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Clock\ClockInterface;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\Config\Definition\Exception\InvalidConfigurationException;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\DependencyInjection\Extension\ExtensionInterface;
use Symfony\Component\DependencyInjection\Reference;
use Symfony\Component\HttpClient\HttpClient;

#[CoversClass(PhilActivitypubBundle::class)]
final class PhilActivitypubBundleTest extends TestCase
{
    private const array ACTORS = ['local_actors' => 'app.actors'];

    /** The stores of each contract: in memory, then in a database. */
    private const array STORES = [
        FollowerStore::class => [InMemoryFollowerStore::class, DbalFollowerStore::class],
        FollowRequestStore::class => [InMemoryFollowRequestStore::class, DbalFollowRequestStore::class],
        FollowingStore::class => [InMemoryFollowingStore::class, DbalFollowingStore::class],
        ObjectStore::class => [InMemoryObjectStore::class, DbalObjectStore::class],
        ServerFailureStore::class => [InMemoryServerFailureStore::class, DbalServerFailureStore::class],
        ActorKeyStore::class => [InMemoryActorKeyStore::class, DbalActorKeyStore::class],
        SignatureVersionStore::class => [InMemorySignatureVersionStore::class, DbalSignatureVersionStore::class],
        SeenSignatureStore::class => [InMemorySeenSignatureStore::class, DbalSeenSignatureStore::class],
    ];

    public function testTheConfigurationIsEnabledByDefault(): void
    {
        self::assertTrue($this->load([])->getParameter('phil_activitypub.enabled'));
    }

    public function testWithoutLocalActorsTheBundleIsIdle(): void
    {
        self::assertFalse($this->load([])->has(Inbox::class));
    }

    public function testTheConfigurationCanBeDisabled(): void
    {
        $container = $this->load([['enabled' => false, ...self::ACTORS]]);

        self::assertFalse($container->getParameter('phil_activitypub.enabled'));
        self::assertFalse($container->has(Inbox::class));
    }

    public function testTheAlias(): void
    {
        self::assertSame('phil_activitypub', $this->extension()->getAlias());
    }

    public function testTheDefaults(): void
    {
        $container = $this->load([self::ACTORS]);

        self::assertSame('app.actors', (string) $container->getAlias(LocalActors::class));
        self::assertSame(InMemoryFollowerStore::class, (string) $container->getAlias(FollowerStore::class));
        self::assertTrue($container->getAlias(FollowerStore::class)->isPublic());
        self::assertSame([['method' => 'reset']], $container->getDefinition(InMemoryFollowerStore::class)->getTag('kernel.reset'));
        self::assertSame(ImmediateDeliveryQueue::class, (string) $container->getAlias(DeliveryQueue::class));
        self::assertTrue($container->getAlias(DeliveryQueue::class)->isPublic());
        self::assertEquals([new Reference(Deliverer::class)], $container->getDefinition(ImmediateDeliveryQueue::class)->getArguments());
        self::assertSame([5.0, 10.0, 1_048_576, 3, 'PhilActivitypub/0.1'], $container->getDefinition('phil_activitypub.limits')->getArguments());
        self::assertSame([['method' => 'reset']], $container->getDefinition('phil_activitypub.http_client')->getTag('kernel.reset'));
        self::assertEquals([null, new Reference('phil_activitypub.limits')], $container->getDefinition('phil_activitypub.http_client')->getArguments());
        self::assertEquals([[], []], $container->getDefinition(InstancePolicy::class)->getArguments());
        self::assertEquals([new Reference(RemoteActors::class), new Reference(SeenSignatureStore::class), new Reference(ClockInterface::class), 300], $container->getDefinition(HttpSignatureVerifier::class)->getArguments());
        self::assertEquals([new Reference(LocalActors::class), []], $container->getDefinition(WebFinger::class)->getArguments());
        self::assertEquals(new Reference(CurrentTexts::class), $container->getDefinition(Inbox::class)->getArgument(6));
        self::assertEquals([new Reference(Inbox::class), new Reference(LocalActors::class), 1_048_576], $container->getDefinition(InboxController::class)->getArguments());
    }

    public function testTheOptions(): void
    {
        $container = $this->load([[
            ...self::ACTORS,
            'hosts' => ['example.com', 'example.com', 'www.example.com'],
            'follower_store' => 'app.followers',
            'delivery' => 'memory',
            'blocked_instances' => ['Spam.example.', 'spam.example', 'bad.example'],
            'allowed_instances' => ['friend.example', 'friend.example', 'pal.example'],
            'signature_max_skew' => 60,
            'user_agent' => 'Site/1.0',
            'timeout' => 2.5,
            'max_bytes' => 65_536,
        ]]);

        self::assertSame('app.followers', (string) $container->getAlias(FollowerStore::class));
        self::assertTrue($container->getAlias(FollowerStore::class)->isPublic());
        self::assertFalse($container->has(InMemoryFollowerStore::class));
        self::assertSame(InMemoryDeliveryQueue::class, (string) $container->getAlias(DeliveryQueue::class));
        self::assertTrue($container->getAlias(DeliveryQueue::class)->isPublic());
        self::assertSame([['method' => 'reset']], $container->getDefinition(InMemoryDeliveryQueue::class)->getTag('kernel.reset'));
        self::assertFalse($container->has(ImmediateDeliveryQueue::class));
        self::assertSame([2.5, 5.0, 65_536, 3, 'Site/1.0'], $container->getDefinition('phil_activitypub.limits')->getArguments());
        self::assertSame([['spam.example', 'bad.example'], ['friend.example', 'pal.example']], $container->getDefinition(InstancePolicy::class)->getArguments());
        self::assertSame(60, $container->getDefinition(HttpSignatureVerifier::class)->getArgument(3));
        self::assertSame(['example.com', 'www.example.com'], $container->getDefinition(WebFinger::class)->getArgument(1));
        self::assertSame(65_536, $container->getDefinition(InboxController::class)->getArgument(2));
    }

    public function testTheServicesWork(): void
    {
        $container = $this->load([[...self::ACTORS, 'hosts' => ['example.com'], 'delivery' => 'memory']]);
        $container->set('app.actors', new Actors(Federation::local()));
        $container->set('event_dispatcher', new Dispatcher());
        $container->set(ClockInterface::class, new MockClock(Federation::at()));

        foreach ([WebFingerController::class, ActorController::class, InboxController::class] as $controller) {
            self::assertSame([[]], $container->getDefinition($controller)->getTag('controller.service_arguments'));
            $container->getDefinition($controller)->setPublic(true);
        }

        foreach ([SafeHttpRemoteActors::class => RemoteActors::class, SafeHttpTransport::class => Transport::class] as $service => $contract) {
            self::assertSame($service, (string) $container->getAlias($contract));
            $container->getAlias($contract)->setPublic(true);
        }

        $container->compile(true);

        self::assertInstanceOf(Inbox::class, $container->get(Inbox::class));
        self::assertInstanceOf(Outbox::class, $container->get(Outbox::class));
        self::assertInstanceOf(Deliverer::class, $container->get(Deliverer::class));
        self::assertInstanceOf(InMemoryFollowerStore::class, $container->get(FollowerStore::class));
        self::assertInstanceOf(SafeHttpRemoteActors::class, $container->get(RemoteActors::class));
        self::assertInstanceOf(SafeHttpTransport::class, $container->get(Transport::class));
        self::assertInstanceOf(WebFingerController::class, $container->get(WebFingerController::class));
        self::assertInstanceOf(ActorController::class, $container->get(ActorController::class));
        self::assertInstanceOf(InboxController::class, $container->get(InboxController::class));
    }

    public function testTheMemoryStoresForgetBetweenRequestsButTheKeys(): void
    {
        $container = $this->load([self::ACTORS]);

        foreach (self::STORES as $contract => [$memory]) {
            self::assertSame($memory, (string) $container->getAlias($contract));
            self::assertTrue($container->getAlias($contract)->isPublic());
            self::assertSame([], $container->getDefinition($memory)->getArguments());
            self::assertSame(InMemoryActorKeyStore::class === $memory ? [] : [['method' => 'reset']], $container->getDefinition($memory)->getTag('kernel.reset'));
        }

        self::assertFalse($container->has(FederationSchemaListener::class));
    }

    public function testTheDoctrineStores(): void
    {
        $container = $this->load([[...self::ACTORS, 'store' => 'doctrine', 'connection' => 'fediverse', 'key_secret' => 's']]);
        $connection = new Reference('doctrine.dbal.fediverse_connection');

        foreach (self::STORES as $contract => [, $doctrine]) {
            self::assertSame($doctrine, (string) $container->getAlias($contract));
            self::assertEquals(DbalActorKeyStore::class === $doctrine ? [$connection, new Reference(KeySeal::class)] : [$connection], $container->getDefinition($doctrine)->getArguments());
            self::assertSame([], $container->getDefinition($doctrine)->getTag('kernel.reset'));
        }

        self::assertSame(['s'], $container->getDefinition(KeySeal::class)->getArguments());
        self::assertEquals([$connection], $container->getDefinition(FederationSchemaListener::class)->getArguments());
        self::assertSame([['event' => 'postGenerateSchema', 'connection' => 'fediverse']], $container->getDefinition(FederationSchemaListener::class)->getTag('doctrine.event_listener'));
        self::assertSame([''], $this->load([[...self::ACTORS, 'store' => 'doctrine']])->getDefinition(KeySeal::class)->getArguments());
    }

    /**
     * @return iterable<string, array{string, ?string, string}>
     */
    public static function followerStores(): iterable
    {
        yield 'with the rest in memory' => ['memory', null, InMemoryFollowerStore::class];
        yield 'with the rest in the database' => ['doctrine', null, DbalFollowerStore::class];
        yield 'in memory apart' => ['doctrine', 'memory', InMemoryFollowerStore::class];
        yield 'in a service' => ['doctrine', 'app.followers', 'app.followers'];
    }

    #[DataProvider('followerStores')]
    public function testWhereTheFollowersAreKept(string $store, ?string $followers, string $service): void
    {
        self::assertSame($service, (string) $this->load([[...self::ACTORS, 'store' => $store, 'follower_store' => $followers]])->getAlias(FollowerStore::class));
    }

    public function testTheMessengerDelivery(): void
    {
        $container = $this->load([[...self::ACTORS, 'delivery' => 'messenger', 'delivery_transport' => 'federation', 'dead_after_days' => 3]]);

        self::assertSame(MessengerDeliveryQueue::class, (string) $container->getAlias(DeliveryQueue::class));
        self::assertTrue($container->getAlias(DeliveryQueue::class)->isPublic());
        self::assertEquals([new Reference('messenger.default_bus'), 'federation'], $container->getDefinition(MessengerDeliveryQueue::class)->getArguments());
        self::assertEquals([new Reference(ServerFailureStore::class), new Reference(ClockInterface::class), 3], $container->getDefinition(ServerWatch::class)->getArguments());
        self::assertEquals([
            new Reference(Deliverer::class), new Reference(ServerWatch::class), new Reference(InstancePolicy::class), new Reference(MessengerDeliveryQueue::class),
            new Reference(CurrentTexts::class), new Reference('logger', ContainerInterface::NULL_ON_INVALID_REFERENCE),
        ], $container->getDefinition(DeliverActivityHandler::class)->getArguments());
        self::assertSame([[]], $container->getDefinition(DeliverActivityHandler::class)->getTag('messenger.message_handler'));
        self::assertFalse($container->has(ImmediateDeliveryQueue::class));
        self::assertFalse($this->load([self::ACTORS])->has(DeliverActivityHandler::class));
        self::assertSame(7, $this->load([[...self::ACTORS, 'delivery' => 'messenger', 'delivery_transport' => 'federation']])->getDefinition(ServerWatch::class)->getArgument(2));
    }

    public function testLocalhostIsReachedWhenTheSiteIsDebuggedOnly(): void
    {
        $container = $this->load([[...self::ACTORS, 'timeout' => 2.0, 'max_bytes' => 65_536]], true);
        $localhost = new Reference(LocalhostHttp::class);
        $client = new Reference('phil_activitypub.http_client');

        self::assertEquals([new Reference('phil_activitypub.localhost_client'), 2.0, 65_536], $container->getDefinition(LocalhostHttp::class)->getArguments());
        self::assertSame([HttpClient::class, 'create'], $container->getDefinition('phil_activitypub.localhost_client')->getFactory());
        self::assertEquals([$client, $localhost], $container->getDefinition(SafeHttpTransport::class)->getArguments());
        self::assertEquals([$client, null, $localhost], $container->getDefinition(SafeHttpDocuments::class)->getArguments());
        self::assertEquals([$client, null, $localhost], $container->getDefinition(SafeHttpRemoteActors::class)->getArguments());
        self::assertEquals([new Reference(SafeHttpDocuments::class), true], $container->getDefinition(SafeHttpWebFinger::class)->getArguments());

        foreach ([$this->load([self::ACTORS]), $this->load([self::ACTORS], false)] as $production) {
            self::assertFalse($production->has(LocalhostHttp::class));
            self::assertFalse($production->has('phil_activitypub.localhost_client'));
            self::assertEquals([$client, null], $production->getDefinition(SafeHttpTransport::class)->getArguments());
            self::assertEquals([new Reference(SafeHttpDocuments::class), false], $production->getDefinition(SafeHttpWebFinger::class)->getArguments());
        }
    }

    public function testAnActorMaySignTheReading(): void
    {
        $container = $this->load([[...self::ACTORS, 'fetch_actor' => 'site']]);

        self::assertEquals([new Reference(LocalActors::class), new Reference(DoubleKnock::class), 'site'], $container->getDefinition(FetchSigner::class)->getArguments());
        self::assertEquals(new Reference(FetchSigner::class), $container->getDefinition(SafeHttpDocuments::class)->getArgument(1));
        self::assertEquals(new Reference(FetchSigner::class), $container->getDefinition(SafeHttpRemoteActors::class)->getArgument(1));
        self::assertFalse($this->load([self::ACTORS])->has(FetchSigner::class));
    }

    public function testTheVotesStayOnTheSiteUnlessAsked(): void
    {
        self::assertFalse($this->load([self::ACTORS])->getDefinition(Votes::class)->getArgument(1));
        self::assertTrue($this->load([[...self::ACTORS, 'federate_votes' => true]])->getDefinition(Votes::class)->getArgument(1));
    }

    public function testThePagesAreAnnouncedWhenAnActorIsNamed(): void
    {
        self::assertFalse($this->load([self::ACTORS])->has(AnnouncePages::class));

        $container = $this->load([[...self::ACTORS, 'pages' => ['actor' => 'site']]]);
        self::assertEquals([
            new Reference(LocalActors::class), new Reference(Publisher::class), new Reference(ObjectStore::class), new Reference(LinkPageNotes::class), 'site',
            new Reference('logger', ContainerInterface::NULL_ON_INVALID_REFERENCE),
        ], $container->getDefinition(AnnouncePages::class)->getArguments());
        self::assertEquals([new Reference(ClockInterface::class)], $container->getDefinition(LinkPageNotes::class)->getArguments());
        self::assertSame([['event' => PagePublished::class, 'method' => 'published'], ['event' => PageRetired::class, 'method' => 'retired']], $container->getDefinition(AnnouncePages::class)->getTag('kernel.event_listener'));

        $container = $this->load([[...self::ACTORS, 'pages' => ['actor' => 'site', 'notes' => 'app.notes']]]);
        self::assertEquals(new Reference('app.notes'), $container->getDefinition(AnnouncePages::class)->getArgument(3));
        self::assertFalse($container->has(LinkPageNotes::class));
    }

    public function testTheSharePageIsThereWhenAsked(): void
    {
        self::assertFalse($this->load([self::ACTORS])->has(ShareController::class));

        $container = $this->load([[...self::ACTORS, 'hosts' => ['example.com'], 'share' => ['enabled' => true, 'layout' => 'base.html.twig']]]);
        self::assertSame([['example.com']], $container->getDefinition(ShareLink::class)->getArguments());
        self::assertTrue($container->getDefinition(ShareLink::class)->isPublic());
        self::assertEquals([new Reference(ShareLink::class), new Reference('twig'), 'base.html.twig'], $container->getDefinition(ShareController::class)->getArguments());
        self::assertSame([[]], $container->getDefinition(ShareController::class)->getTag('controller.service_arguments'));
    }

    public function testWhatAnApplicationCallsIsPublic(): void
    {
        $container = $this->load([self::ACTORS]);
        $public = [Deliverer::class, Outbox::class, Followers::class, Follows::class, Inbox::class, Publisher::class, GroupRelay::class, Votes::class, ActorFinder::class, KeyRing::class, KeyRotation::class, Departure::class];

        foreach ($public as $service) {
            self::assertTrue($container->getDefinition($service)->isPublic(), $service);
        }

        self::assertSame([['event' => ActivityReceived::class]], $container->getDefinition(Replies::class)->getTag('kernel.event_listener'));
        self::assertSame([['command' => 'phil:activitypub:rotate-key', 'description' => 'Replaces the key an actor signs with, and tells the servers of its followers']], $container->getDefinition(RotateKeyCommand::class)->getTag('console.command'));

        foreach ([OutboxController::class, ObjectController::class, FollowersController::class] as $controller) {
            self::assertSame([[]], $container->getDefinition($controller)->getTag('controller.service_arguments'));
        }
    }

    public function testADepartureHoldsBackTheTextsThatWait(): void
    {
        $container = $this->load([self::ACTORS]);

        self::assertEquals(new Reference(CurrentTexts::class), $container->getDefinition(Departure::class)->getArgument(6));
        self::assertEquals(new Reference(LocalActors::class), $container->getDefinition(CurrentTexts::class)->getArgument(2));
    }

    public function testTheServicesOfTheApplicationWork(): void
    {
        $container = $this->load([[...self::ACTORS, 'hosts' => ['example.com'], 'delivery' => 'memory', 'fetch_actor' => 'alice', 'pages' => ['actor' => 'alice']]], true);
        $container->set('app.actors', new Actors(Federation::local()));
        $container->set('event_dispatcher', new Dispatcher());
        $container->set(ClockInterface::class, new MockClock(Federation::at()));

        $services = [Followers::class, Follows::class, Publisher::class, GroupRelay::class, Votes::class, ActorFinder::class, KeyRing::class, KeyRotation::class, Departure::class, Replies::class, RotateKeyCommand::class, OutboxController::class, ObjectController::class, FollowersController::class, AnnouncePages::class];

        foreach ($services as $service) {
            $container->getDefinition($service)->setPublic(true);
        }

        $container->compile(true);

        foreach ($services as $service) {
            self::assertInstanceOf($service, $container->get($service));
        }
    }

    /**
     * @return iterable<string, array{array<string, mixed>}>
     */
    public static function invalid(): iterable
    {
        yield 'skew too short' => [['signature_max_skew' => 29]];
        yield 'skew too long' => [['signature_max_skew' => 3601]];
        yield 'unknown delivery' => [['delivery' => 'pigeon']];
        yield 'messenger without transport' => [['delivery' => 'messenger']];
        yield 'messenger with an empty transport' => [['delivery' => 'messenger', 'delivery_transport' => '']];
        yield 'unknown store' => [['store' => 'file']];
        yield 'empty connection' => [['connection' => '']];
        yield 'no day before a server is dead' => [['dead_after_days' => 0]];
        yield 'too many days before a server is dead' => [['dead_after_days' => 366]];
        yield 'empty layout' => [['share' => ['layout' => '']]];
        yield 'empty follower store' => [['follower_store' => '']];
        yield 'empty host' => [['hosts' => ['']]];
        yield 'empty blocked server' => [['blocked_instances' => ['']]];
        yield 'blocked address' => [['blocked_instances' => ['https://spam.example']]];
        yield 'allowed address' => [['allowed_instances' => ['https://friend.example']]];
        yield 'empty allowed server' => [['allowed_instances' => ['']]];
        yield 'empty user agent' => [['user_agent' => '']];
        yield 'timeout too short' => [['timeout' => 0.09]];
        yield 'timeout too long' => [['timeout' => 1000.0]];
        yield 'too few bytes' => [['max_bytes' => 0]];
        yield 'too many bytes' => [['max_bytes' => \PHP_INT_MAX]];
    }

    /**
     * @param array<string, mixed> $config
     */
    #[DataProvider('invalid')]
    public function testAnInvalidOptionIsRefused(array $config): void
    {
        $this->expectException(InvalidConfigurationException::class);

        $this->load([[...self::ACTORS, ...$config]]);
    }

    /**
     * @return iterable<string, array{array<string, mixed>}>
     */
    public static function bounds(): iterable
    {
        yield 'shortest skew' => [['signature_max_skew' => 30]];
        yield 'longest skew' => [['signature_max_skew' => 3600]];
        yield 'shortest timeout' => [['timeout' => 0.1]];
        yield 'no follower store of its own' => [['follower_store' => null]];
        yield 'one day before a server is dead' => [['dead_after_days' => 1]];
        yield 'a year before a server is dead' => [['dead_after_days' => 365]];
        yield 'immediate delivery' => [['delivery' => 'immediate']];
        yield 'memory delivery' => [['delivery' => 'memory']];
    }

    /**
     * @param array<string, mixed> $config
     */
    #[DataProvider('bounds')]
    public function testTheBoundsAreAccepted(array $config): void
    {
        self::assertTrue($this->load([[...self::ACTORS, ...$config]])->has(Inbox::class));
    }

    /**
     * @param list<array<string, mixed>> $configs
     */
    private function load(array $configs, ?bool $debug = null): ContainerBuilder
    {
        $container = new ContainerBuilder();

        if (null !== $debug) {
            $container->setParameter('kernel.debug', $debug);
        }

        $this->extension()->load($configs, $container);

        return $container;
    }

    private function extension(): ExtensionInterface
    {
        $extension = new PhilActivitypubBundle()->getContainerExtension();
        self::assertInstanceOf(ExtensionInterface::class, $extension);

        return $extension;
    }
}
