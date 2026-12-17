<?php

declare(strict_types=1);

namespace Phil\FraudSignalsBundle\Tests\Unit;

use Override;
use Phil\FraudSignals\Contract\CounterStoreInterface;
use Phil\FraudSignals\Contract\SignalInterface;
use Phil\FraudSignals\Decision;
use Phil\FraudSignals\Digester;
use Phil\FraudSignals\FraudAssessor;
use Phil\FraudSignals\InMemoryCounterStore;
use Phil\FraudSignals\Policy;
use Phil\FraudSignals\Submission;
use Phil\FraudSignalsBundle\Infrastructure\Cache\CacheCounterStore;
use Phil\FraudSignalsBundle\Infrastructure\Console\FetchListsCommand;
use Phil\FraudSignalsBundle\Infrastructure\DependencyInjection\FraudSignalsServices;
use Phil\FraudSignalsBundle\Infrastructure\Lists\ListedSignal;
use Phil\FraudSignalsBundle\Infrastructure\Lists\ListFiles;
use Phil\FraudSignalsBundle\Infrastructure\Lists\ListSource;
use Phil\FraudSignalsBundle\PhilFraudSignalsBundle;
use Phil\FraudSignalsBundle\Tests\Fixture\AlwaysSignal;
use Phil\FraudSignalsBundle\Tests\Fixture\RecordingLockStore;
use Phil\FraudSignalsBundle\Tests\Fixture\RecordingLogger;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Cache\Adapter\ArrayAdapter;
use Symfony\Component\Clock\Clock;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\Clock\NativeClock;
use Symfony\Component\Config\Definition\ConfigurationInterface;
use Symfony\Component\Config\Definition\Exception\InvalidConfigurationException;
use Symfony\Component\Config\Definition\Processor;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\DependencyInjection\Definition;
use Symfony\Component\DependencyInjection\Extension\ConfigurationExtensionInterface;
use Symfony\Component\DependencyInjection\Extension\ExtensionInterface;
use Symfony\Component\DependencyInjection\Reference;
use Symfony\Component\Lock\LockFactory;

#[CoversClass(PhilFraudSignalsBundle::class)]
#[CoversClass(FraudSignalsServices::class)]
final class PhilFraudSignalsBundleTest extends TestCase
{
    private const string SECRET = 'a test secret of thirty-two bytes or more';

    private string $directory;

    #[Override]
    protected function setUp(): void
    {
        $this->directory = sys_get_temp_dir().'/phil-fraud-signals-bundle-'.bin2hex(random_bytes(6));
        Clock::set(new MockClock('2026-12-15 10:00:00'));
    }

    #[Override]
    protected function tearDown(): void
    {
        Clock::set(new NativeClock());

        foreach ($this->paths(glob($this->directory.'/*')) as $file) {
            unlink($file);
        }

        if (is_dir($this->directory)) {
            rmdir($this->directory);
        }
    }

    public function testTheAlias(): void
    {
        self::assertSame('phil_fraud_signals', $this->extension()->getAlias());
    }

    public function testTheDefaults(): void
    {
        self::assertSame([
            'secret' => '%kernel.secret%',
            'policy' => ['review' => 30, 'hold' => 70, 'observe' => true, 'observing' => []],
            'store' => 'cache',
            'cache_pool' => 'cache.app',
            'lock_factory' => 'lock.factory',
            'lists_directory' => '%kernel.project_dir%/var/fraud-signals',
            'http_client' => 'http_client',
            'signals' => [
                'country_mismatches' => [],
                'card_attempts' => ['enabled' => false, 'threshold' => 4, 'weight' => 40],
                'velocity' => [],
                'ip_lists' => [],
                'email_domain_lists' => [],
            ],
        ], $this->process([]));
    }

    public function testWithoutSignalsEveryoneIsAccepted(): void
    {
        $container = $this->container([]);

        $assessment = $this->assessor($container)->assess(Submission::order(billingCountry: 'CA', shippingCountry: 'FR', cardAttempts: 20));

        self::assertSame(Decision::Accept, $assessment->decision);
        self::assertSame([], $assessment->findings);
        self::assertFalse($container->has(Digester::class), 'the digests are for the velocity signals only');
    }

    public function testEverySignalOfTheConfigurationDecides(): void
    {
        new ListFiles()->write($this->directory.'/ip.tor.txt', "192.0.2.0/24\n");
        new ListFiles()->write($this->directory.'/disposable.txt', "mailinator.com\n");
        $container = $this->container([
            'policy' => ['review' => 20, 'hold' => 90, 'observe' => false],
            'store' => 'memory',
            'lists_directory' => $this->directory,
            'signals' => [
                'country_mismatches' => [['first' => 'billing', 'second' => 'shipping', 'weight' => 10]],
                'card_attempts' => ['threshold' => 3, 'weight' => 11],
                'velocity' => ['email' => ['limit' => 1, 'window' => 60, 'weight' => 12]],
                'ip_lists' => ['tor' => ['weight' => 13]],
                'email_domain_lists' => ['disposable' => ['weight' => 14, 'file' => $this->directory.'/disposable.txt', 'max_entries' => 5]],
            ],
        ]);
        $assessor = $this->assessor($container);
        $order = Submission::order(email: 'ana@mailinator.com', ip: '192.0.2.7', billingCountry: 'CA', shippingCountry: 'FR', cardAttempts: 3);

        $first = $assessor->assess($order);
        self::assertSame(['country.billing-shipping', 'card.attempts', 'ip.tor', 'email.disposable'], $first->signals());
        self::assertSame(48, $first->score);
        self::assertSame(Decision::Review, $first->decision);

        $second = $assessor->assess($order);
        self::assertSame(['country.billing-shipping', 'card.attempts', 'velocity.email', 'ip.tor', 'email.disposable'], $second->signals());
        self::assertSame(60, $second->score);
        self::assertInstanceOf(InMemoryCounterStore::class, $container->get(CounterStoreInterface::class));
        self::assertSame(1, $container->get(CounterStoreInterface::class)->count());
        $digests = (fn (): array => $this->windows)->call($container->get(CounterStoreInterface::class));
        self::assertStringNotContainsString('mailinator', (string) array_key_first($digests), 'the store sees only the digest');
    }

    public function testThePolicyObservesAsConfigured(): void
    {
        $logger = new RecordingLogger();
        $container = $this->container([
            'policy' => ['review' => 10, 'hold' => 20, 'observe' => false, 'observing' => ['card.attempts', 'card.attempts']],
            'signals' => ['card_attempts' => ['enabled' => true, 'threshold' => 2, 'weight' => 50]],
        ], $logger);

        $assessment = $this->assessor($container)->assess(Submission::order(cardAttempts: 2));

        self::assertSame(Decision::Accept, $assessment->decision);
        self::assertSame(Decision::Hold, $assessment->wouldBe);
        self::assertTrue($assessment->isObserved());
        self::assertCount(1, $logger->records);
        $policy = $container->get(Policy::class);
        self::assertInstanceOf(Policy::class, $policy);
        self::assertSame([10, 20, false, ['card.attempts']], [$policy->review, $policy->hold, $policy->observe, $policy->observing]);
    }

    public function testObservingEverySignalAcceptsEveryone(): void
    {
        $container = $this->container([
            'policy' => ['observe' => true],
            'signals' => ['card_attempts' => ['enabled' => true, 'weight' => 100]],
        ]);

        $assessment = $this->assessor($container)->assess(Submission::order(cardAttempts: 9));

        self::assertSame(Decision::Accept, $assessment->decision);
        self::assertSame(Decision::Hold, $assessment->wouldBe);
    }

    public function testTheVelocityCountsInTheCachePoolUnderItsLock(): void
    {
        $locks = new RecordingLockStore();
        $container = $this->container([
            'secret' => self::SECRET,
            'policy' => ['observe' => false],
            'cache_pool' => 'counters',
            'lock_factory' => 'counters.locks',
            'signals' => ['velocity' => [
                'shipping-address' => ['limit' => 1, 'window' => 3_600, 'weight' => 40],
                'ip-network' => ['limit' => 5, 'window' => 60, 'weight' => 5],
            ]],
        ], services: ['counters' => new ArrayAdapter(), 'counters.locks' => new LockFactory($locks)]);
        $assessor = $this->assessor($container);

        $assessor->assess(Submission::order(shippingAddress: '12 rue Ste-Anne'));

        $assessment = $assessor->assess(Submission::order(shippingAddress: '12, Rue  Ste Anne'));

        self::assertSame(['velocity.shipping-address'], $assessment->signals());
        self::assertSame(Decision::Review, $assessment->decision);
        self::assertInstanceOf(CacheCounterStore::class, $container->get(CounterStoreInterface::class));
        self::assertCount(4, $locks->calls);
        $pool = $container->get('counters');
        self::assertInstanceOf(ArrayAdapter::class, $pool);
        self::assertCount(1, $pool->getValues());
    }

    public function testWithoutALockFactoryTheCacheCountsUnlocked(): void
    {
        $container = $this->container([
            'cache_pool' => 'counters',
            'lock_factory' => null,
            'signals' => ['velocity' => ['email' => ['limit' => 1, 'window' => 60, 'weight' => 40]]],
        ], services: ['counters' => new ArrayAdapter(), 'lock.factory' => new LockFactory(new RecordingLockStore())]);

        $store = $container->get(CounterStoreInterface::class);
        self::assertInstanceOf(CacheCounterStore::class, $store);
        self::assertNull((fn (): ?LockFactory => $this->locks)->call($store));
    }

    public function testAnAbsentLockFactoryIsNone(): void
    {
        $container = $this->container([
            'cache_pool' => 'counters',
            'signals' => ['velocity' => ['email' => ['limit' => 1, 'window' => 60, 'weight' => 40]]],
        ], services: ['counters' => new ArrayAdapter()]);

        $store = $container->get(CounterStoreInterface::class);
        self::assertInstanceOf(CacheCounterStore::class, $store);
        self::assertNull((fn (): ?LockFactory => $this->locks)->call($store));
    }

    public function testTheApplicationsStoreCounts(): void
    {
        $store = new InMemoryCounterStore(new MockClock());
        $container = $this->container([
            'store' => 'app.counters',
            'signals' => ['velocity' => ['payment-fingerprint' => ['limit' => 1, 'window' => 60, 'weight' => 40]]],
        ], services: ['app.counters' => $store]);

        $this->assessor($container)->assess(Submission::order(paymentFingerprint: 'card-1'));

        self::assertSame($store, $container->get(CounterStoreInterface::class));
        self::assertSame(1, $store->count());
        self::assertFalse($container->has(CacheCounterStore::class));
        self::assertFalse($container->has(InMemoryCounterStore::class));
    }

    public function testAnApplicationsOwnSignalIsReadByAutoconfiguration(): void
    {
        $container = $this->container(['policy' => ['review' => 5, 'observe' => false]], services: [], build: static function (ContainerBuilder $container): void {
            $container->register('app.signal', AlwaysSignal::class)->setAutoconfigured(true);
        });

        $assessment = $this->assessor($container)->assess(Submission::signUp());

        self::assertSame(['app.always'], $assessment->signals());
        self::assertSame(Decision::Review, $assessment->decision);
    }

    public function testTheCommandKnowsEveryList(): void
    {
        $container = $this->container([
            'lists_directory' => '/lists',
            'signals' => [
                'ip_lists' => ['tor' => ['url' => 'https://lists.example/tor.txt', 'weight' => 10]],
                'email_domain_lists' => ['disposable' => ['file' => '/elsewhere/disposable.txt', 'weight' => 10, 'max_entries' => 7]],
            ],
        ]);

        $definition = $container->getDefinition(FetchListsCommand::class);
        self::assertTrue($definition->hasTag('console.command'));
        $command = $container->get(FetchListsCommand::class);
        self::assertInstanceOf(FetchListsCommand::class, $command);
        $lists = (fn (): array => $this->lists)->call($command);
        self::assertEquals([
            new ListSource('ip.tor', true, '/lists/ip.tor.txt', 'https://lists.example/tor.txt', 200_000),
            new ListSource('email.disposable', false, '/elsewhere/disposable.txt', null, 7),
        ], $lists);
    }

    public function testEachSignalIsAServiceOfItsName(): void
    {
        $container = $this->loaded([
            'lists_directory' => '/lists',
            'signals' => [
                'country_mismatches' => [['first' => 'billing', 'second' => 'card', 'weight' => 1], ['first' => 'shipping', 'second' => 'card', 'weight' => 1], ['first' => 'card', 'second' => 'billing', 'weight' => 1]],
                'card_attempts' => ['enabled' => true],
                'velocity' => ['ip-network' => ['limit' => 1, 'window' => 60, 'weight' => 1]],
                'ip_lists' => ['tor-exit' => ['weight' => 1]],
                'email_domain_lists' => ['disposable' => ['weight' => 1]],
            ],
        ]);

        self::assertSame([
            'phil_fraud_signals.signal.country.billing-card',
            'phil_fraud_signals.signal.country.shipping-card',
            'phil_fraud_signals.signal.country.card-billing',
            'phil_fraud_signals.signal.card.attempts',
            'phil_fraud_signals.signal.velocity.ip-network',
            'phil_fraud_signals.signal.ip.tor-exit',
            'phil_fraud_signals.signal.email.disposable',
        ], array_keys($container->findTaggedServiceIds(FraudSignalsServices::SIGNAL_TAG)));
        self::assertTrue($container->hasDefinition(Digester::class));

        $tor = $container->getDefinition('phil_fraud_signals.signal.ip.tor-exit');
        self::assertSame(ListedSignal::class, $tor->getClass());
        self::assertEquals([new Reference(ListFiles::class), new Definition(ListSource::class, ['ip.tor-exit', true, '/lists/ip.tor-exit.txt', null, 200_000]), 'tor-exit', 1], $tor->getArguments());
        $disposable = $container->getDefinition('phil_fraud_signals.signal.email.disposable');
        self::assertSame(ListedSignal::class, $disposable->getClass());
        self::assertEquals(new Definition(ListSource::class, ['email.disposable', false, '/lists/email.disposable.txt', null, 200_000]), $disposable->getArgument(1));
    }

    public function testAListChangedOnDiskCountsWithoutANewContainer(): void
    {
        $system = new ArrayAdapter();
        new ListFiles()->write($this->directory.'/ip.tor.txt', "192.0.2.0/24\n");
        $container = $this->container([
            'policy' => ['observe' => false],
            'lists_directory' => $this->directory,
            'signals' => ['ip_lists' => ['tor' => ['weight' => 40]]],
        ], services: ['cache.system' => $system]);
        $assessor = $this->assessor($container);

        self::assertSame(['ip.tor'], $assessor->assess(Submission::signUp(ip: '192.0.2.7'))->signals());
        self::assertSame([], $assessor->assess(Submission::signUp(ip: '198.51.100.7'))->signals());
        self::assertCount(1, $system->getValues(), 'the list is analysed once, for every worker');

        new ListFiles()->write($this->directory.'/ip.tor.txt', "198.51.100.0/24\n");

        self::assertSame(['ip.tor'], $assessor->assess(Submission::signUp(ip: '198.51.100.7'))->signals());
        self::assertSame([], $assessor->assess(Submission::signUp(ip: '192.0.2.7'))->signals());
        self::assertCount(2, $system->getValues());
    }

    public function testTheListsAreKeptInTheSystemCacheWhenThereIsOne(): void
    {
        $cache = $this->loaded([])->getDefinition(ListFiles::class)->getArgument(1);

        self::assertEquals(new Reference('cache.system', ContainerInterface::NULL_ON_INVALID_REFERENCE), $cache);
    }

    public function testWithoutVelocityThereIsNoDigester(): void
    {
        self::assertFalse($this->loaded(['signals' => ['card_attempts' => ['enabled' => true]]])->hasDefinition(Digester::class));
    }

    public function testTheWarningsGoToTheChannelOfTheFraudSignals(): void
    {
        $container = $this->loaded([]);

        foreach ([FraudAssessor::class, ListFiles::class] as $id) {
            self::assertSame([['channel' => 'fraud_signals']], $container->getDefinition($id)->getTag('monolog.logger'));
            $logger = $container->getDefinition($id)->getArgument(FraudAssessor::class === $id ? 2 : 0);
            self::assertInstanceOf(Reference::class, $logger);
            self::assertSame('logger', (string) $logger);
        }
    }

    public function testTheBoundsAreAccepted(): void
    {
        $lowest = $this->process([
            'policy' => ['review' => 1, 'hold' => 1, 'observe' => false],
            'signals' => [
                'country_mismatches' => [['first' => 'ip', 'second' => 'declared', 'weight' => 1]],
                'card_attempts' => ['threshold' => 2, 'weight' => 1],
                'velocity' => ['email' => ['limit' => 1, 'window' => 1, 'weight' => 1]],
                'ip_lists' => ['a' => ['weight' => 1, 'max_entries' => 1]],
                'email_domain_lists' => ['b' => ['weight' => 1, 'max_entries' => 1]],
            ],
        ]);
        $highest = $this->process([
            'policy' => ['review' => 100, 'hold' => 100],
            'signals' => [
                'country_mismatches' => [['first' => 'ip', 'second' => 'declared', 'weight' => 100]],
                'card_attempts' => ['threshold' => 1_000, 'weight' => 100],
                'velocity' => ['email' => ['limit' => 10_000, 'window' => 2_592_000, 'weight' => 100]],
                'ip_lists' => [str_repeat('a', 32) => ['weight' => 100, 'max_entries' => 200_000]],
                'email_domain_lists' => ['b' => ['weight' => 100, 'max_entries' => 200_000]],
            ],
        ]);

        self::assertSame(['review' => 1, 'hold' => 1, 'observe' => false, 'observing' => []], $lowest['policy']);
        self::assertSame(['review' => 100, 'hold' => 100, 'observe' => true, 'observing' => []], $highest['policy']);
    }

    /**
     * @return iterable<string, array{array<string, mixed>, string}>
     */
    public static function invalidConfigurations(): iterable
    {
        yield 'a hold under the review' => [['policy' => ['review' => 50, 'hold' => 40]], 'The hold score is at least the review score.'];
        yield 'a review of 0' => [['policy' => ['review' => 0]], 'phil_fraud_signals.policy.review'];
        yield 'a hold over 100' => [['policy' => ['hold' => 101]], 'phil_fraud_signals.policy.hold'];
        yield 'an unknown country source' => [['signals' => ['country_mismatches' => [['first' => 'billing', 'second' => 'moon', 'weight' => 1]]]], '"moon" is not allowed'];
        yield 'one source twice' => [['signals' => ['country_mismatches' => [['first' => 'card', 'second' => 'card', 'weight' => 1]]]], 'A country mismatch compares two different sources.'];
        yield 'one pair twice' => [['signals' => ['country_mismatches' => [['first' => 'card', 'second' => 'ip', 'weight' => 1], ['first' => 'card', 'second' => 'ip', 'weight' => 2]]]], 'Each pair of countries is compared once.'];
        yield 'a weight of 0' => [['signals' => ['country_mismatches' => [['first' => 'card', 'second' => 'ip', 'weight' => 0]]]], 'weight'];
        yield 'a threshold of 1' => [['signals' => ['card_attempts' => ['threshold' => 1]]], 'threshold'];
        yield 'a threshold over 1 000' => [['signals' => ['card_attempts' => ['threshold' => 1_001]]], 'threshold'];
        yield 'a card weight of 0' => [['signals' => ['card_attempts' => ['weight' => 0]]], 'weight'];
        yield 'a card weight over 100' => [['signals' => ['card_attempts' => ['weight' => 101]]], 'weight'];
        yield 'a limit of 0' => [['signals' => ['velocity' => ['email' => ['limit' => 0, 'window' => 60, 'weight' => 1]]]], 'limit'];
        yield 'a window of 0' => [['signals' => ['velocity' => ['email' => ['limit' => 1, 'window' => 0, 'weight' => 1]]]], 'window'];
        yield 'a list bound of 0' => [['signals' => ['ip_lists' => ['tor' => ['weight' => 1, 'max_entries' => 0]]]], 'max_entries'];
        yield 'an ip list bound over the library' => [['signals' => ['ip_lists' => ['tor' => ['weight' => 1, 'max_entries' => 200_001]]]], 'max_entries'];
        yield 'a velocity without its weight' => [['signals' => ['velocity' => ['email' => ['limit' => 1, 'window' => 60]]]], 'weight'];
        yield 'a hold of 0 under a review of 1' => [['policy' => ['review' => 1, 'hold' => 0]], 'The hold score is at least the review score.'];
        yield 'an unknown velocity' => [['signals' => ['velocity' => ['phone' => ['limit' => 1, 'window' => 60, 'weight' => 1]]]], 'A velocity counts one of email, shipping-address, ip-network, payment-fingerprint.'];
        yield 'a window over 30 days' => [['signals' => ['velocity' => ['email' => ['limit' => 1, 'window' => 2_592_001, 'weight' => 1]]]], 'window'];
        yield 'a limit over 10 000' => [['signals' => ['velocity' => ['email' => ['limit' => 10_001, 'window' => 60, 'weight' => 1]]]], 'limit'];
        yield 'a list named in capitals' => [['signals' => ['ip_lists' => ['Tor' => ['weight' => 1]]]], 'The name of a list is 1 to 32 lowercase letters, digits and hyphens.'];
        yield 'a list named too long' => [['signals' => ['email_domain_lists' => [str_repeat('a', 33) => ['weight' => 1]]]], 'The name of a list'];
        yield 'a list over http' => [['signals' => ['ip_lists' => ['tor' => ['url' => 'http://lists.example/tor.txt', 'weight' => 1]]]], 'A list is downloaded over HTTPS'];
        yield 'a list at no address' => [['signals' => ['ip_lists' => ['tor' => ['url' => 'https://', 'weight' => 1]]]], 'A list is downloaded over HTTPS'];
        yield 'a list address that is no text' => [['signals' => ['ip_lists' => ['tor' => ['url' => 5, 'weight' => 1]]]], 'A list is downloaded over HTTPS'];
        yield 'a list bound over the library' => [['signals' => ['email_domain_lists' => ['d' => ['weight' => 1, 'max_entries' => 200_001]]]], 'max_entries'];
        yield 'an empty store' => [['store' => ''], 'store'];
    }

    /**
     * @param array<string, mixed> $config
     */
    #[DataProvider('invalidConfigurations')]
    public function testAnInvalidConfigurationIsRefused(array $config, string $message): void
    {
        $this->expectException(InvalidConfigurationException::class);
        $this->expectExceptionMessageIsOrContains($message);

        $this->process($config);
    }

    public function testTheBuildAutoconfiguresTheSignals(): void
    {
        $container = new ContainerBuilder();
        new PhilFraudSignalsBundle()->build($container);

        $autoconfigured = $container->getAutoconfiguredInstanceof();
        self::assertArrayHasKey(SignalInterface::class, $autoconfigured);
        self::assertTrue($autoconfigured[SignalInterface::class]->hasTag(FraudSignalsServices::SIGNAL_TAG));
    }

    /**
     * @param array<string, mixed> $config
     *
     * @return array<array-key, mixed>
     */
    private function process(array $config): array
    {
        $extension = $this->extension();
        self::assertInstanceOf(ConfigurationExtensionInterface::class, $extension);
        $configuration = $extension->getConfiguration([], new ContainerBuilder());
        self::assertInstanceOf(ConfigurationInterface::class, $configuration);

        return new Processor()->processConfiguration($configuration, [$config]);
    }

    /**
     * @param array<string, mixed> $config
     */
    private function loaded(array $config): ContainerBuilder
    {
        $container = new ContainerBuilder();
        $this->extension()->load([$config], $container);

        return $container;
    }

    /**
     * @param array<string, mixed>                    $config
     * @param array<string, object>                   $services
     * @param (callable(ContainerBuilder): void)|null $build
     */
    private function container(array $config, ?RecordingLogger $logger = null, array $services = [], ?callable $build = null): ContainerBuilder
    {
        $container = new ContainerBuilder();
        $container->setParameter('kernel.secret', self::SECRET);
        $container->setParameter('kernel.project_dir', $this->directory);
        new PhilFraudSignalsBundle()->build($container);
        $this->extension()->load([$config], $container);

        // Synthetic, as a kernel's services are to a bundle: defined before the compilation, given after it.
        $services += ['cache.app' => new ArrayAdapter()];

        if ($logger instanceof RecordingLogger) {
            $services['logger'] = $logger;
        }

        foreach (array_keys($services) as $id) {
            $container->register($id)->setSynthetic(true)->setPublic(true);
        }

        if (null !== $build) {
            $build($container);
        }

        $container->getAlias(CounterStoreInterface::class)->setPublic(true);
        $container->getDefinition(Policy::class)->setPublic(true);
        $container->getDefinition(FetchListsCommand::class)->setPublic(true);
        $container->compile(true);

        foreach ($services as $id => $service) {
            $container->set($id, $service);
        }

        return $container;
    }

    private function assessor(ContainerBuilder $container): FraudAssessor
    {
        $assessor = $container->get(FraudAssessor::class);
        self::assertInstanceOf(FraudAssessor::class, $assessor);

        return $assessor;
    }

    private function extension(): ExtensionInterface
    {
        $extension = new PhilFraudSignalsBundle()->getContainerExtension();
        self::assertInstanceOf(ExtensionInterface::class, $extension);

        return $extension;
    }

    /**
     * @param list<string>|false $paths
     *
     * @return list<string>
     */
    private function paths(array|false $paths): array
    {
        return false === $paths ? [] : $paths;
    }
}
