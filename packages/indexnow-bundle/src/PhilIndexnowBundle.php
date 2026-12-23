<?php

declare(strict_types=1);

namespace Phil\IndexnowBundle;

use Override;
use Phil\Indexnow\Contract\SubmissionSender;
use Phil\Indexnow\HttpSubmissionSender;
use Phil\Indexnow\IndexNow;
use Phil\Indexnow\IndexNowListener;
use Phil\Indexnow\Key;
use Phil\Indexnow\Site;
use Phil\IndexnowBundle\Infrastructure\Event\FlushIndexNow;
use Phil\IndexnowBundle\Infrastructure\Http\KeyFileController;
use Phil\Publishing\PagePublished;
use Phil\Publishing\PageRetired;
use Phil\Url\Url;
use Symfony\Component\Clock\Clock;
use Symfony\Component\Config\Definition\Configurator\DefinitionConfigurator;
use Symfony\Component\DependencyInjection\Argument\ServiceClosureArgument;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\DependencyInjection\Definition;
use Symfony\Component\DependencyInjection\Kernel\AbstractBundle;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;
use Symfony\Component\DependencyInjection\Reference;
use Symfony\Component\Messenger\Event\WorkerMessageHandledEvent;

/**
 * IndexNow in a Symfony application: the sites and their keys, the key file served by `config/routes.php`, the pages
 * of each `PagePublished` and `PageRetired` queued, and the queue submitted once the response is sent, a command has
 * run or a Messenger worker has handled a message.
 *
 * ```yaml
 * phil_indexnow:
 *     sites:
 *         - { host: example.org, key: '%env(INDEXNOW_KEY)%' }
 *     endpoint: https://api.indexnow.org/indexnow
 *     timeout: 10
 * ```
 */
final class PhilIndexnowBundle extends AbstractBundle
{
    /**
     * When the queue is submitted. Naming the Messenger event loads nothing: the bundle does not need Messenger.
     */
    public const array FLUSH_EVENTS = ['kernel.terminate', 'console.terminate', WorkerMessageHandledEvent::class];

    #[Override]
    protected string $extensionAlias = 'phil_indexnow';

    #[Override]
    public function configure(DefinitionConfigurator $definition): void
    {
        $definition->rootNode()
            ->children()
                ->booleanNode('enabled')
                    ->info("Registers the bundle's services.")
                    ->defaultTrue()
                ->end()
                ->arrayNode('sites')
                    ->info('The hosts whose pages are submitted, each with its own key. The list of an environment replaces the whole list.')
                    ->performNoDeepMerging()
                    ->arrayPrototype()
                        ->children()
                            ->scalarNode('host')
                                ->info('The host name, in lowercase, such as "example.org".')
                                ->isRequired()
                                ->cannotBeEmpty()
                            ->end()
                            ->scalarNode('key')
                                ->info('The key, 8 to 128 letters, digits or hyphens; keep it in the secrets.')
                                ->isRequired()
                                ->cannotBeEmpty()
                            ->end()
                            ->scalarNode('key_location')
                                ->info('The address of the key file when it is not /{key}.txt: it then vouches only for the addresses under its folder.')
                                ->defaultNull()
                            ->end()
                        ->end()
                    ->end()
                ->end()
                ->scalarNode('endpoint')
                    ->info('The IndexNow endpoint the submissions go to, an https address.')
                    ->cannotBeEmpty()
                    ->defaultValue(HttpSubmissionSender::DEFAULT_ENDPOINT)
                ->end()
                ->floatNode('timeout')
                    ->info('The most seconds a submission waits for the endpoint.')
                    ->min(0.001)
                    ->defaultValue(HttpSubmissionSender::DEFAULT_TIMEOUT)
                ->end()
                ->scalarNode('http_client')
                    ->info('The service of the HTTP client that submits.')
                    ->cannotBeEmpty()
                    ->defaultValue('http_client')
                ->end()
            ->end();
    }

    /**
     * @param array<array-key, mixed> $config the configuration, processed by the tree above
     */
    #[Override]
    public function loadExtension(array $config, ContainerConfigurator $container, ContainerBuilder $builder): void
    {
        /** @var array{enabled: bool, sites: list<array{host: string, key: string, key_location: ?string}>, endpoint: string, timeout: float, http_client: string} $config */
        $builder->setParameter('phil_indexnow.enabled', $config['enabled']);

        if (!$config['enabled']) {
            return;
        }

        $services = $container->services();

        $services->set(HttpSubmissionSender::class)->args([new Reference($config['http_client']), $config['endpoint'], $config['timeout']]);
        $services->alias(SubmissionSender::class, HttpSubmissionSender::class);

        // The keys come from the secrets, read at run time: each site is built then, not here.
        $services->set(IndexNow::class)
            ->args([
                array_map($this->site(...), $config['sites']),
                new Reference(SubmissionSender::class),
                new Reference('logger', ContainerInterface::IGNORE_ON_INVALID_REFERENCE),
            ])
            ->tag('monolog.logger', ['channel' => 'indexnow'])
            ->public();

        $services->set(IndexNowListener::class)
            ->args([new Reference(IndexNow::class)])
            ->tag('kernel.event_listener', ['event' => PagePublished::class])
            ->tag('kernel.event_listener', ['event' => PageRetired::class]);

        $services->set('phil_indexnow.clock', Clock::class)->factory(Clock::get(...));

        $flush = $services->set(FlushIndexNow::class)
            ->args([
                new ServiceClosureArgument(new Reference(IndexNow::class, ContainerInterface::IGNORE_ON_UNINITIALIZED_REFERENCE)),
                new Reference('phil_indexnow.clock'),
                new Reference('logger', ContainerInterface::IGNORE_ON_INVALID_REFERENCE),
            ])
            ->tag('monolog.logger', ['channel' => 'indexnow']);

        foreach (self::FLUSH_EVENTS as $event) {
            // Last, after the listeners that may still publish a page.
            $flush->tag('kernel.event_listener', ['event' => $event, 'priority' => -1024]);
        }

        $services->set(KeyFileController::class)
            ->args([new Reference(IndexNow::class)])
            ->tag('controller.service_arguments')
            ->public();
    }

    /**
     * @param array{host: string, key: string, key_location: ?string} $site
     */
    private function site(array $site): Definition
    {
        $location = null === $site['key_location'] ? null : new Definition(Url::class, [$site['key_location']])->setFactory([Url::class, 'fromString']);

        return new Definition(Site::class, [$site['host'], new Definition(Key::class, [$site['key'], $location])]);
    }
}
