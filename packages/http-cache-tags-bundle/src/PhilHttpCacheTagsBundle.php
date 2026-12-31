<?php

declare(strict_types=1);

namespace Phil\HttpCacheTagsBundle;

use Override;
use Phil\HttpCacheTagsBundle\Application\CacheContext;
use Phil\HttpCacheTagsBundle\Application\CacheTagPurger;
use Phil\HttpCacheTagsBundle\Application\CacheTagResolver;
use Phil\HttpCacheTagsBundle\Application\ContextFingerprint;
use Phil\HttpCacheTagsBundle\Application\Contract\PurgeCursor;
use Phil\HttpCacheTagsBundle\Application\Invalidator;
use Phil\HttpCacheTagsBundle\Application\ResponseTags;
use Phil\HttpCacheTagsBundle\Application\ScheduledChanges;
use Phil\HttpCacheTagsBundle\Infrastructure\Cache\CachePurgeCursor;
use Phil\HttpCacheTagsBundle\Infrastructure\Console\PurgeScheduledCommand;
use Phil\HttpCacheTagsBundle\Infrastructure\Doctrine\InvalidateOnFlushListener;
use Phil\HttpCacheTagsBundle\Infrastructure\Http\ContextCookieListener;
use Phil\HttpCacheTagsBundle\Infrastructure\Http\InvalidationFlushListener;
use Phil\HttpCacheTagsBundle\Infrastructure\Http\ResponseTagsListener;
use Phil\HttpCacheTagsBundle\Infrastructure\Purger\CloudflarePurger;
use Phil\HttpCacheTagsBundle\Infrastructure\Purger\VarnishPurger;
use Phil\HttpCacheTagsBundle\Infrastructure\Twig\CacheTagExtension;
use Psr\Cache\CacheItemPoolInterface;
use Psr\Clock\ClockInterface;
use Symfony\Component\Config\Definition\Configurator\DefinitionConfigurator;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\DependencyInjection\Argument\TaggedIteratorArgument;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\DependencyInjection\Kernel\AbstractBundle;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;
use Symfony\Component\DependencyInjection\Reference;
use Symfony\Component\HttpKernel\EventListener\ProfilerListener;
use Symfony\Component\HttpKernel\EventListener\SessionListener;
use Symfony\Component\Messenger\Event\WorkerMessageFailedEvent;
use Symfony\Component\Messenger\Event\WorkerMessageHandledEvent;
use Twig\Attribute\AsTwigFunction;

/**
 * HTTP cache tags: gathered while a response is rendered — a controller's `#[CacheTag]`, a template's `cache_tag()`,
 * `ResponseTags` —, written into the header the cache in front reads, with the shortest lifetime and the `Vary` of the
 * fragments; purged at the end of a request, a command or a worker's message when an entity changes, is published or
 * withdrawn by schedule, or the application says so, from Varnish or Cloudflare.
 */
final class PhilHttpCacheTagsBundle extends AbstractBundle
{
    public const string RESOLVER_TAG = 'phil_http_cache_tags.resolver';

    public const string CONTEXT_TAG = 'phil_http_cache_tags.context';

    public const string SCHEDULE_TAG = 'phil_http_cache_tags.schedule';

    /** Messenger's events, only named in listener tags: the bundle does not require Messenger. */
    public const string WORKER_MESSAGE_HANDLED = WorkerMessageHandledEvent::class;

    public const string WORKER_MESSAGE_FAILED = WorkerMessageFailedEvent::class;

    private const array HEADERS = ['xkey' => ['xkey', ' '], 'cache-tag' => ['Cache-Tag', ','], 'surrogate-key' => ['Surrogate-Key', ' ']];

    #[Override]
    protected string $extensionAlias = 'phil_http_cache_tags';

    #[Override]
    public function configure(DefinitionConfigurator $definition): void
    {
        $definition->rootNode()
            ->children()
                ->enumNode('header')
                    ->info('The header the cache in front reads: xkey for Varnish, cache-tag for Cloudflare, surrogate-key for Fastly.')
                    ->values(array_keys(self::HEADERS))
                    ->defaultValue('xkey')
                ->end()
                ->enumNode('purger')
                    ->info('Which cache to purge: none, varnish or cloudflare; a CacheTagPurger service of the application replaces it.')
                    ->values(['none', 'varnish', 'cloudflare'])
                    ->defaultValue('none')
                ->end()
                ->arrayNode('http')
                    ->info('The HTTP client of the purgers, and how long a purge call may take.')
                    ->addDefaultsIfNotSet()
                    ->children()
                        ->scalarNode('client')->info('The service id of the HTTP client.')->defaultValue('http_client')->cannotBeEmpty()->end()
                        ->floatNode('timeout')->info('The longest wait for a byte of an answer, in seconds.')->defaultValue(VarnishPurger::TIMEOUT)->min(0.001)->max(300.0)->end()
                        ->floatNode('max_duration')->info('The longest call, in seconds.')->defaultValue(VarnishPurger::MAX_DURATION)->min(0.001)->max(300.0)->end()
                    ->end()
                ->end()
                ->arrayNode('varnish')
                    ->addDefaultsIfNotSet()
                    ->children()
                        ->arrayNode('urls')->scalarPrototype()->end()->defaultValue([])->end()
                        ->scalarNode('header')->defaultValue('xkey-purge')->cannotBeEmpty()->end()
                    ->end()
                ->end()
                ->arrayNode('cloudflare')
                    ->addDefaultsIfNotSet()
                    ->children()
                        ->scalarNode('zone')->defaultNull()->end()
                        ->scalarNode('token')->defaultNull()->end()
                    ->end()
                ->end()
                ->booleanNode('invalidate_entities')
                    ->info('Whether the tags of the entities a Doctrine flush changes are invalidated.')
                    ->defaultTrue()
                ->end()
                ->arrayNode('context')
                    ->info('The fingerprint of the CacheContext services, kept in a cookie the cache in front adds to its key.')
                    ->addDefaultsIfNotSet()
                    ->children()
                        ->scalarNode('cookie')
                            ->info('The name of the cookie.')
                            ->defaultValue('phil_cache_context')
                            ->validate()
                                ->ifTrue(static fn (bool|float|int|string|null $name): bool => 1 !== preg_match('/^[A-Za-z0-9_-]{1,64}$/D', (string) $name))
                                ->thenInvalid('A cookie name is 1 to 64 letters, digits, "_" or "-": %s is not.')
                            ->end()
                        ->end()
                        ->integerNode('max_variants')
                            ->info('How many variants of a page the contexts may make together, each cached apart.')
                            ->defaultValue(32)
                            ->min(1)
                            ->max(1024)
                        ->end()
                    ->end()
                ->end()
            ->end()
            ->validate()
                ->ifTrue($this->lacksVarnishUrls(...))
                ->thenInvalid('Purging Varnish needs its URLs: phil_http_cache_tags.varnish.urls.')
            ->end()
            ->validate()
                ->ifTrue($this->lacksCloudflareSettings(...))
                ->thenInvalid('Purging Cloudflare needs its zone and an API token: phil_http_cache_tags.cloudflare.')
            ->end();
    }

    /**
     * @param array{purger: string, varnish: array{urls: list<string>}} $config
     */
    private function lacksVarnishUrls(array $config): bool
    {
        return 'varnish' === $config['purger'] && [] === $config['varnish']['urls'];
    }

    /**
     * @param array{purger: string, cloudflare: array{zone: ?string, token: ?string}} $config
     */
    private function lacksCloudflareSettings(array $config): bool
    {
        return 'cloudflare' === $config['purger'] && (null === $config['cloudflare']['zone'] || null === $config['cloudflare']['token']);
    }

    /**
     * @param array<array-key, mixed> $config
     */
    #[Override]
    public function loadExtension(array $config, ContainerConfigurator $container, ContainerBuilder $builder): void
    {
        /** @var array{header: string, purger: string, http: array{client: string, timeout: float, max_duration: float}, varnish: array{urls: list<string>, header: string}, cloudflare: array{zone: ?string, token: ?string}, invalidate_entities: bool, context: array{cookie: string, max_variants: positive-int}} $config */
        $builder->registerForAutoconfiguration(CacheTagResolver::class)->addTag(self::RESOLVER_TAG);
        $builder->registerForAutoconfiguration(CacheContext::class)->addTag(self::CONTEXT_TAG);
        $builder->registerForAutoconfiguration(ScheduledChanges::class)->addTag(self::SCHEDULE_TAG);
        $services = $container->services();
        [$header, $separator] = self::HEADERS[$config['header']];

        $services->set(ResponseTags::class)->tag('kernel.reset', ['method' => 'reset'])->public();
        // The tags are written once every listener that may still add one has run: after the session listener, the
        // last of the framework's to change the response, and before the profiler, so that its snapshot shows them.
        $services->set(ResponseTagsListener::class)
            ->args([new Reference(ResponseTags::class), $header, $separator])
            ->tag('kernel.event_listener', ['event' => 'kernel.controller', 'method' => 'onController'])
            ->tag('kernel.event_listener', ['event' => 'kernel.response', 'method' => 'onResponse', 'after' => SessionListener::class, 'before' => ProfilerListener::class]);

        $services->set(ContextFingerprint::class)
            ->args([new TaggedIteratorArgument(self::CONTEXT_TAG), '%kernel.secret%', $config['context']['max_variants']])
            ->public();
        $services->set(ContextCookieListener::class)
            ->args([new Reference(ContextFingerprint::class), $config['context']['cookie']])
            ->tag('kernel.event_listener', ['event' => 'kernel.response', 'method' => 'onResponse']);

        if ('varnish' === $config['purger']) {
            $services->set(VarnishPurger::class)->args([new Reference($config['http']['client']), $config['varnish']['urls'], $config['varnish']['header'], $config['http']['timeout'], $config['http']['max_duration']]);
            $services->alias(CacheTagPurger::class, VarnishPurger::class);
        }

        if ('cloudflare' === $config['purger']) {
            $services->set(CloudflarePurger::class)->args([new Reference($config['http']['client']), $config['cloudflare']['zone'], $config['cloudflare']['token'], $config['http']['timeout'], $config['http']['max_duration']]);
            $services->alias(CacheTagPurger::class, CloudflarePurger::class);
        }

        $services->set(Invalidator::class)
            ->args([new Reference(CacheTagPurger::class, ContainerInterface::NULL_ON_INVALID_REFERENCE), new TaggedIteratorArgument(self::RESOLVER_TAG)])
            ->public();
        $services->set(InvalidationFlushListener::class)
            ->args([new Reference(Invalidator::class), new Reference('logger', ContainerInterface::NULL_ON_INVALID_REFERENCE)])
            ->tag('kernel.event_listener', ['event' => 'kernel.terminate'])
            ->tag('kernel.event_listener', ['event' => 'console.terminate'])
            ->tag('kernel.event_listener', ['event' => self::WORKER_MESSAGE_HANDLED])
            ->tag('kernel.event_listener', ['event' => self::WORKER_MESSAGE_FAILED])
            ->tag('monolog.logger', ['channel' => 'http_cache']);

        if ($config['invalidate_entities']) {
            $services->set(InvalidateOnFlushListener::class)
                ->args([new Reference(Invalidator::class)])
                ->tag('doctrine.event_listener', ['event' => 'onFlush']);
        }

        if (interface_exists(CacheItemPoolInterface::class)) {
            $services->set(CachePurgeCursor::class)->args([new Reference('cache.app')]);
            $services->alias(PurgeCursor::class, CachePurgeCursor::class);
        }

        if (class_exists(Command::class)) {
            $services->set(PurgeScheduledCommand::class)
                ->args([new Reference(Invalidator::class), new TaggedIteratorArgument(self::SCHEDULE_TAG), new Reference(ClockInterface::class, ContainerInterface::NULL_ON_INVALID_REFERENCE), new Reference(PurgeCursor::class, ContainerInterface::NULL_ON_INVALID_REFERENCE)])
                ->tag('console.command', ['command' => PurgeScheduledCommand::NAME, 'description' => PurgeScheduledCommand::DESCRIPTION]);
        }

        if (class_exists(AsTwigFunction::class)) {
            $services->set(CacheTagExtension::class)
                ->args([new Reference(ResponseTags::class)])
                ->tag('twig.attribute_extension')
                ->tag('twig.runtime');
        }
    }
}
