<?php

declare(strict_types=1);

namespace Phil\IdentityProviderAppleBundle\Tests\Unit\Infrastructure;

use Override;
use Phil\IdentityProviderAppleBundle\Application\AppleKeys;
use Phil\IdentityProviderAppleBundle\Application\AppleSettings;
use Phil\IdentityProviderAppleBundle\Application\AppleSignIn;
use Phil\IdentityProviderAppleBundle\Application\Contract\TeamKeyInterface;
use Phil\IdentityProviderAppleBundle\Application\NotificationReceiver;
use Phil\IdentityProviderAppleBundle\Application\NotificationSettings;
use Phil\IdentityProviderAppleBundle\Infrastructure\DependencyInjection\AppleServices;
use Phil\IdentityProviderAppleBundle\Infrastructure\Federation\AppleProvider;
use Phil\IdentityProviderAppleBundle\Infrastructure\Http\NotificationController;
use Phil\IdentityProviderAppleBundle\Infrastructure\Signing\PemTeamKey;
use Phil\IdentityProviderAppleBundle\PhilIdentityProviderAppleBundle;
use Phil\IdentityProviderAppleBundle\Tests\Fixture\FakeApple;
use Phil\IdentityProviderBundle\Application\Sessions;
use Phil\IdentityProviderBundle\Domain\Contract\AccountRepository;
use Phil\IdentityProviderBundle\Domain\Contract\LinkedIdentityRepository;
use Phil\IdentityProviderBundle\Infrastructure\Memory\InMemoryAccountRepository;
use Phil\IdentityProviderBundle\Infrastructure\Memory\InMemoryLinkedIdentityRepository;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Cache\Adapter\ArrayAdapter;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\Config\Definition\Exception\InvalidConfigurationException;
use Symfony\Component\Config\FileLocator;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\DependencyInjection\Definition;
use Symfony\Component\DependencyInjection\Reference;
use Symfony\Component\Lock\LockFactory;
use Symfony\Component\Lock\Store\InMemoryStore;
use Symfony\Component\Routing\Loader\PhpFileLoader;

#[CoversClass(PhilIdentityProviderAppleBundle::class)]
#[CoversClass(AppleServices::class)]
final class PhilIdentityProviderAppleBundleTest extends TestCase
{
    public function testTheProviderIsTaggedForTheIdentityBundle(): void
    {
        $container = $this->container([]);

        self::assertSame('phil_identity_provider_apple', new PhilIdentityProviderAppleBundle()->getContainerExtension()?->getAlias());
        self::assertSame([[]], $container->getDefinition(AppleProvider::class)->getTag('phil_identity_provider.external_provider'));
        self::assertSame([['method' => 'reset']], $container->getDefinition(AppleServices::TRANSPORT)->getTag('kernel.reset'));
        self::assertSame([['method' => 'reset']], $container->getDefinition(AppleServices::DISCOVERY)->getTag('kernel.reset'));
        self::assertTrue($container->getDefinition(NotificationController::class)->hasTag('controller.service_arguments'));
        self::assertNull($container->getDefinition(NotificationController::class)->getArgument(0));
        self::assertFalse($container->hasDefinition(NotificationReceiver::class));
        self::assertSame(PemTeamKey::class, (string) $container->getAlias(TeamKeyInterface::class));

        $container->compile(true);
        $settings = $container->get(AppleSettings::class);
        self::assertInstanceOf(AppleSettings::class, $settings);
        self::assertSame(FakeApple::SERVICES_ID, $settings->servicesId);
        self::assertSame(FakeApple::TEAM_ID, $settings->teamId);
        self::assertSame(FakeApple::KEY_ID, $settings->keyId);
        self::assertSame(['name', 'email'], $settings->scopes);
        self::assertSame(60, $settings->clockSkew);
        self::assertSame(600, $settings->attemptLifetime);
        self::assertInstanceOf(AppleSignIn::class, $container->get(AppleSignIn::class));
        self::assertInstanceOf(AppleProvider::class, $container->get(AppleProvider::class));
        $key = $container->get(TeamKeyInterface::class);
        self::assertInstanceOf(PemTeamKey::class, $key);
        self::assertTrue(FakeApple::teamKeySigned('input', $key->sign('input')), 'The team key comes from Symfony secrets.');
    }

    public function testTheSettingsFollowTheConfiguration(): void
    {
        $container = $this->container(['scopes' => ['email'], 'clock_skew' => 0, 'attempt_lifetime' => 60]);
        $container->compile(true);

        $settings = $container->get(AppleSettings::class);

        self::assertInstanceOf(AppleSettings::class, $settings);
        self::assertSame(['email'], $settings->scopes);
        self::assertSame(0, $settings->clockSkew);
        self::assertSame(60, $settings->attemptLifetime);
    }

    public function testTheUpperBoundsAreAccepted(): void
    {
        $container = $this->container(['clock_skew' => 300, 'attempt_lifetime' => 3600, 'notifications' => ['enabled' => true, 'audiences' => [FakeApple::SERVICES_ID], 'max_age' => 2_592_000]]);
        $container->compile(true);

        $settings = $container->get(AppleSettings::class);
        $notifications = $container->get(NotificationSettings::class);
        self::assertInstanceOf(AppleSettings::class, $settings);
        self::assertInstanceOf(NotificationSettings::class, $notifications);
        self::assertSame(300, $settings->clockSkew);
        self::assertSame(3600, $settings->attemptLifetime);
        self::assertSame(2_592_000, $notifications->maxAge);
    }

    public function testTheShortestAgeIsAccepted(): void
    {
        $container = $this->container(['notifications' => ['enabled' => true, 'audiences' => [FakeApple::SERVICES_ID], 'max_age' => 60]]);
        $container->compile(true);

        $notifications = $container->get(NotificationSettings::class);
        self::assertInstanceOf(NotificationSettings::class, $notifications);
        self::assertSame(60, $notifications->maxAge);
    }

    public function testNoScopeMayBeAskedFor(): void
    {
        $container = $this->container(['scopes' => []]);
        $container->compile(true);

        $settings = $container->get(AppleSettings::class);

        self::assertInstanceOf(AppleSettings::class, $settings);
        self::assertSame([], $settings->scopes);
    }

    public function testAKeyKeptInAKmsIsAService(): void
    {
        $container = $this->container(['team_key' => null, 'team_key_service' => 'app.kms_key']);
        $container->register('app.kms_key', KmsKey::class);

        self::assertFalse($container->hasDefinition(PemTeamKey::class));
        self::assertSame('app.kms_key', (string) $container->getAlias(TeamKeyInterface::class));
        $container->compile(true);
        self::assertInstanceOf(KmsKey::class, $container->get(TeamKeyInterface::class));
    }

    public function testTheServicesOfSymfonysOpenIdConnectPieces(): void
    {
        $container = $this->container(['clock_skew' => 30, 'attempt_lifetime' => 120, 'cache_pool' => 'my_pool', 'clock' => 'my_clock']);
        $transport = new Reference(AppleServices::TRANSPORT);

        self::assertEquals([$transport, new Reference('my_pool'), 'https://appleid.apple.com/.well-known/openid-configuration', 'https://appleid.apple.com', 86_400, 'phil_identity_provider_apple.discovery', ['authorization_endpoint', 'token_endpoint']], $container->getDefinition(AppleServices::DISCOVERY)->getArguments());
        self::assertEquals([$transport, new Reference('my_pool'), new Reference('my_clock'), new Reference('logger', ContainerInterface::NULL_ON_INVALID_REFERENCE)], $container->getDefinition(AppleKeys::class)->getArguments());

        $signIn = $container->getDefinition(AppleSignIn::class)->getArguments();
        [, $client, , $idTokens, , , $attempts, $clock, $logger] = $signIn;
        self::assertInstanceOf(Definition::class, $client);
        self::assertInstanceOf(Definition::class, $idTokens);
        self::assertInstanceOf(Definition::class, $attempts);
        self::assertSame(FakeApple::SERVICES_ID, $client->getArgument(2));
        $secret = $client->getArgument(3);
        self::assertInstanceOf(Definition::class, $secret);
        self::assertEquals([new Reference(AppleSettings::class), new Reference(TeamKeyInterface::class), new Reference('my_clock')], $secret->getArguments());
        self::assertEquals([new Reference('my_clock'), 30], $idTokens->getArguments());
        self::assertEquals([new Reference('my_pool'), 120], $attempts->getArguments());
        self::assertEquals(new Reference('my_clock'), $clock);
        self::assertEquals(new Reference('logger', ContainerInterface::NULL_ON_INVALID_REFERENCE), $logger);
        self::assertEquals([new Reference(AppleSignIn::class), new Reference(AppleSettings::class), new Reference('my_clock')], $container->getDefinition(AppleProvider::class)->getArguments());
    }

    public function testTheReceiverOfNotifications(): void
    {
        $container = $this->container(['notifications' => ['enabled' => true, 'audiences' => ['com.example.app', FakeApple::SERVICES_ID], 'max_age' => 3600, 'unlink_on_consent_revoked' => true, 'unlink_on_account_deleted' => false, 'lock_factory' => 'app.locks']]);

        self::assertEquals(new Reference(NotificationReceiver::class), $container->getDefinition(NotificationController::class)->getArgument(0));
        $receiver = $container->getDefinition(NotificationReceiver::class)->getArguments();
        self::assertInstanceOf(Definition::class, $receiver[1]);
        self::assertEquals([new Reference('cache.app'), new Reference('app.locks'), 3600], $receiver[1]->getArguments());
        self::assertEquals(new Reference('event_dispatcher', ContainerInterface::NULL_ON_INVALID_REFERENCE), $receiver[4]);
        self::assertInstanceOf(Definition::class, $receiver[2]);
        self::assertEquals(new Reference(Sessions::class, ContainerInterface::NULL_ON_INVALID_REFERENCE), $receiver[2]->getArgument(2));
        self::assertInstanceOf(Definition::class, $receiver[0]);
        self::assertEquals(new Reference('clock'), $receiver[0]->getArgument(2));

        $container->compile(true);
        $settings = $container->get(NotificationSettings::class);
        self::assertInstanceOf(NotificationSettings::class, $settings);
        self::assertSame(['com.example.app', FakeApple::SERVICES_ID], $settings->audiences);
        self::assertSame(3600, $settings->maxAge);
        self::assertTrue($settings->unlinkOnConsentRevoked);
        self::assertFalse($settings->unlinkOnAccountDeleted);
        self::assertSame(60, $settings->clockSkew);
        self::assertInstanceOf(NotificationController::class, $container->get(NotificationController::class));
    }

    public function testTheDefaultsOfTheReceiver(): void
    {
        $container = $this->container(['clock_skew' => 10, 'notifications' => ['enabled' => true, 'audiences' => ['a', 'b']]]);
        $replays = $container->getDefinition(NotificationReceiver::class)->getArgument(1);
        self::assertInstanceOf(Definition::class, $replays);
        self::assertEquals([new Reference('cache.app'), new Reference('lock.factory'), 86_400], $replays->getArguments());

        $container->compile(true);
        $settings = $container->get(NotificationSettings::class);
        self::assertInstanceOf(NotificationSettings::class, $settings);
        self::assertSame(['a', 'b'], $settings->audiences);
        self::assertFalse($settings->unlinkOnConsentRevoked);
        self::assertTrue($settings->unlinkOnAccountDeleted);
        self::assertSame(10, $settings->clockSkew);
    }

    public function testAnHttpClientOfTheApplicationIsWrapped(): void
    {
        $client = $this->container(['http_client' => 'my_client'])->getDefinition(AppleServices::TRANSPORT)->getArgument(0);
        $default = $this->container([])->getDefinition(AppleServices::TRANSPORT)->getArgument(0);

        self::assertInstanceOf(Definition::class, $client);
        self::assertEquals(new Reference('my_client'), $client->getArgument(0));
        self::assertInstanceOf(Definition::class, $default);
        self::assertNull($default->getArgument(0));
    }

    public function testTheEndpointIsPublicToTheRouter(): void
    {
        self::assertTrue($this->loaded([])->getDefinition(NotificationController::class)->isPublic());
    }

    public function testTheBundleCanBeTurnedOff(): void
    {
        self::assertFalse($this->container(['enabled' => false])->hasDefinition(AppleProvider::class));
    }

    /**
     * @param array<string, mixed> $config
     */
    #[DataProvider('invalid')]
    public function testAnInvalidConfigurationIsRefused(array $config, string $message): void
    {
        $this->expectException(InvalidConfigurationException::class);
        $this->expectExceptionMessageIsOrContains($message);

        $this->container($config);
    }

    /**
     * @return iterable<string, array{array<string, mixed>, string}>
     */
    public static function invalid(): iterable
    {
        $either = 'Give the team key either as "team_key", from Symfony secrets, or as "team_key_service", not both.';

        yield 'the key itself' => [['team_key' => FakeApple::teamKey()], 'The team key goes in Symfony secrets, "%env(APPLE_TEAM_KEY)%", never in the configuration.'];
        yield 'two keys' => [['team_key_service' => 'app.kms_key'], $either];
        yield 'no key' => [['team_key' => null], $either];
        yield 'another scope' => [['scopes' => ['openid']], 'openid'];
        yield 'an empty Services ID' => [['services_id' => ''], 'services_id'];
        yield 'a skew too large' => [['clock_skew' => 301], 'clock_skew'];
        yield 'a negative skew' => [['clock_skew' => -1], 'clock_skew'];
        yield 'a lifetime too short' => [['attempt_lifetime' => 59], 'attempt_lifetime'];
        yield 'a lifetime too long' => [['attempt_lifetime' => 3601], 'attempt_lifetime'];
        yield 'an age too short' => [['notifications' => ['max_age' => 59]], 'max_age'];
        yield 'an age too long' => [['notifications' => ['max_age' => 2_592_001]], 'max_age'];
        yield 'an empty audience' => [['notifications' => ['audiences' => ['']]], 'audiences'];
        yield 'a receiver without audiences' => [['notifications' => ['enabled' => true]], 'List in "notifications.audiences" the identifiers Apple\'s notifications are meant for: the primary App ID the Services ID is grouped under.'];
    }

    public function testATeamKeyThatIsNotAStringIsLeftToTheTree(): void
    {
        $this->expectException(InvalidConfigurationException::class);
        $this->expectExceptionMessageMatches('/team_key/');

        $this->container(['team_key' => ['PRIVATE KEY']]);
    }

    public function testTheRouteOfTheReceiver(): void
    {
        $routes = new PhpFileLoader(new FileLocator(\dirname(__DIR__, 3).'/config'))->load('routes.php');
        $route = $routes->get(NotificationController::ROUTE);

        self::assertNotNull($route);
        self::assertSame('/notifications', $route->getPath());
        self::assertSame(['POST'], $route->getMethods());
        self::assertSame(NotificationController::class, $route->getDefault('_controller'));
        self::assertTrue($route->getDefault('_stateless'));
    }

    /**
     * @param array<string, mixed> $config
     */
    private function container(array $config): ContainerBuilder
    {
        $container = $this->loaded($config);

        foreach ($container->getDefinitions() as $definition) {
            $definition->setPublic(true);
        }

        foreach ($container->getAliases() as $alias) {
            $alias->setPublic(true);
        }

        return $container;
    }

    /**
     * @param array<string, mixed> $config
     */
    private function loaded(array $config): ContainerBuilder
    {
        $container = new ContainerBuilder();
        $container->setParameter('kernel.environment', 'test');
        $container->setParameter('kernel.build_dir', sys_get_temp_dir());
        $container->setParameter('kernel.debug', false);
        $container->setParameter('env(APPLE_TEAM_KEY)', FakeApple::teamKey());
        $container->register('clock', MockClock::class);
        $container->register('my_clock', MockClock::class);
        $container->register('cache.app', ArrayAdapter::class);
        $container->register('my_pool', ArrayAdapter::class);
        $container->register('lock.factory', LockFactory::class)->setArguments([new Definition(InMemoryStore::class)]);
        $container->register('app.locks', LockFactory::class)->setArguments([new Definition(InMemoryStore::class)]);
        $container->register(LinkedIdentityRepository::class, InMemoryLinkedIdentityRepository::class);
        $container->register(AccountRepository::class, InMemoryAccountRepository::class);

        $extension = new PhilIdentityProviderAppleBundle()->getContainerExtension();
        self::assertNotNull($extension);
        $container->registerExtension($extension);
        $extension->load([array_replace_recursive([
            'services_id' => FakeApple::SERVICES_ID,
            'team_id' => FakeApple::TEAM_ID,
            'key_id' => FakeApple::KEY_ID,
            'team_key' => '%env(APPLE_TEAM_KEY)%',
        ], $config)], $container);

        return $container;
    }
}

/**
 * A key kept in a KMS, which signs without handing the key over.
 */
final class KmsKey implements TeamKeyInterface
{
    #[Override]
    public function sign(string $input): string
    {
        return str_repeat("\x01", 64);
    }
}
