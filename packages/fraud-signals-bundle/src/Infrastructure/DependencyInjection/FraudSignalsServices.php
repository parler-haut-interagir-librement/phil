<?php

declare(strict_types=1);

namespace Phil\FraudSignalsBundle\Infrastructure\DependencyInjection;

use Phil\FraudSignals\Contract\CounterStoreInterface;
use Phil\FraudSignals\CountrySource;
use Phil\FraudSignals\Digester;
use Phil\FraudSignals\DomainList;
use Phil\FraudSignals\FraudAssessor;
use Phil\FraudSignals\InMemoryCounterStore;
use Phil\FraudSignals\IpRangeList;
use Phil\FraudSignals\Policy;
use Phil\FraudSignals\Signal\CardAttempts;
use Phil\FraudSignals\Signal\CountryMismatch;
use Phil\FraudSignals\Signal\ListedEmailDomain;
use Phil\FraudSignals\Signal\ListedIp;
use Phil\FraudSignals\Signal\Velocity;
use Phil\FraudSignals\VelocityKey;
use Phil\FraudSignalsBundle\Infrastructure\Cache\CacheCounterStore;
use Phil\FraudSignalsBundle\Infrastructure\Console\FetchListsCommand;
use Phil\FraudSignalsBundle\Infrastructure\Lists\ListFiles;
use Phil\FraudSignalsBundle\Infrastructure\Lists\ListSource;
use Symfony\Component\Clock\Clock;
use Symfony\Component\DependencyInjection\Argument\TaggedIteratorArgument;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\DependencyInjection\Definition;
use Symfony\Component\DependencyInjection\Reference;

/**
 * The bundle's services: the policy, one signal per entry of the configuration, the counter store and the lists they
 * read, the assessor over every tagged signal, and the command that downloads the lists.
 *
 * @phpstan-type ListConfig array{url: ?string, file: ?string, weight: int, max_entries: int<1, max>}
 * @phpstan-type Config array{
 *     secret: string,
 *     policy: array{review: int, hold: int, observe: bool, observing: list<string>},
 *     store: string,
 *     cache_pool: string,
 *     lock_factory: ?string,
 *     lists_directory: string,
 *     http_client: string,
 *     signals: array{
 *         country_mismatches: list<array{first: string, second: string, weight: int}>,
 *         card_attempts: array{enabled: bool, threshold: int, weight: int},
 *         velocity: array<string, array{limit: int, window: int, weight: int}>,
 *         ip_lists: array<string, ListConfig>,
 *         email_domain_lists: array<string, ListConfig>,
 *     },
 * }
 */
final class FraudSignalsServices
{
    /** The tag of every signal the assessor reads; an application's own signals get it by autoconfiguration. */
    public const string SIGNAL_TAG = 'phil_fraud_signals.signal';

    public const string SIGNAL_PREFIX = 'phil_fraud_signals.signal.';

    private function __construct()
    {
    }

    /**
     * @param Config $config
     */
    public static function register(ContainerBuilder $container, array $config): void
    {
        $logger = new Reference('logger', ContainerInterface::NULL_ON_INVALID_REFERENCE);
        $policy = $config['policy'];
        $container->register(Policy::class, Policy::class)
            ->setFactory([Policy::class, 'of'])
            ->setArguments([$policy['review'], $policy['hold'], $policy['observe'], $policy['observing']]);

        self::store($container, $config);
        self::signals($container, $config);
        $lists = self::lists($container, $config);

        $container->register(FraudAssessor::class, FraudAssessor::class)
            ->setArguments([new TaggedIteratorArgument(self::SIGNAL_TAG), new Reference(Policy::class), $logger])
            ->addTag('monolog.logger', ['channel' => 'fraud_signals'])
            ->setPublic(true);
        $container->register(FetchListsCommand::class, FetchListsCommand::class)
            ->setArguments([$lists, new Reference(ListFiles::class), new Reference($config['http_client'], ContainerInterface::NULL_ON_INVALID_REFERENCE)])
            ->addTag('console.command');
    }

    /**
     * @param Config $config
     */
    private static function store(ContainerBuilder $container, array $config): void
    {
        // Without a clock of its own, Symfony's Clock follows the global clock, which a test may set.
        $clock = new Definition(Clock::class);

        match ($config['store']) {
            'cache' => $container->register(CacheCounterStore::class, CacheCounterStore::class)->setArguments([
                new Reference($config['cache_pool']),
                $clock,
                null === $config['lock_factory'] ? null : new Reference($config['lock_factory'], ContainerInterface::NULL_ON_INVALID_REFERENCE),
            ]),
            'memory' => $container->register(InMemoryCounterStore::class, InMemoryCounterStore::class)->setArguments([$clock]),
            default => null,
        };

        $container->setAlias(CounterStoreInterface::class, match ($config['store']) {
            'cache' => CacheCounterStore::class,
            'memory' => InMemoryCounterStore::class,
            default => $config['store'],
        });
    }

    /**
     * @param Config $config
     */
    private static function signals(ContainerBuilder $container, array $config): void
    {
        $signals = $config['signals'];

        foreach ($signals['country_mismatches'] as $pair) {
            self::signal($container, 'country.'.$pair['first'].'-'.$pair['second'], CountryMismatch::class, [
                CountrySource::from($pair['first']),
                CountrySource::from($pair['second']),
                $pair['weight'],
            ]);
        }

        if ($signals['card_attempts']['enabled']) {
            self::signal($container, 'card.attempts', CardAttempts::class, [$signals['card_attempts']['threshold'], $signals['card_attempts']['weight']]);
        }

        if ([] === $signals['velocity']) {
            return;
        }

        $container->register(Digester::class, Digester::class)->setArguments([$config['secret']]);

        foreach ($signals['velocity'] as $key => $velocity) {
            self::signal($container, 'velocity.'.$key, Velocity::class, [
                VelocityKey::from($key),
                new Reference(Digester::class),
                new Reference(CounterStoreInterface::class),
                $velocity['limit'],
                $velocity['window'],
                $velocity['weight'],
            ]);
        }
    }

    /**
     * @param Config $config
     *
     * @return list<Definition> the sources of the lists, for the command
     */
    private static function lists(ContainerBuilder $container, array $config): array
    {
        $container->register(ListFiles::class, ListFiles::class)
            ->setArguments([new Reference('logger', ContainerInterface::NULL_ON_INVALID_REFERENCE)])
            ->addTag('monolog.logger', ['channel' => 'fraud_signals']);
        $sources = [];

        foreach ([true, false] as $ipAddresses) {
            $lists = $ipAddresses ? $config['signals']['ip_lists'] : $config['signals']['email_domain_lists'];

            foreach ($lists as $name => $list) {
                $signal = ($ipAddresses ? 'ip.' : 'email.').$name;
                $file = $list['file'] ?? $config['lists_directory'].'/'.$signal.'.txt';
                $sources[] = new Definition(ListSource::class, [$signal, $ipAddresses, $file, $list['url'], $list['max_entries']]);
                $read = new Definition($ipAddresses ? IpRangeList::class : DomainList::class, [$signal, $file, $list['max_entries']])
                    ->setFactory([new Reference(ListFiles::class), $ipAddresses ? 'ipRanges' : 'domains']);
                self::signal($container, $signal, $ipAddresses ? ListedIp::class : ListedEmailDomain::class, [$name, $read, $list['weight']]);
            }
        }

        return $sources;
    }

    /**
     * @param class-string $class
     * @param list<mixed>  $arguments
     */
    private static function signal(ContainerBuilder $container, string $name, string $class, array $arguments): void
    {
        $container->register(self::SIGNAL_PREFIX.$name, $class)
            ->setArguments($arguments)
            ->addTag(self::SIGNAL_TAG);
    }
}
