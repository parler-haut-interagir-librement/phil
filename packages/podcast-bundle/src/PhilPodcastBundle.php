<?php

declare(strict_types=1);

namespace Phil\PodcastBundle;

use Override;
use Phil\PodcastBundle\Infrastructure\DependencyInjection\OptionalServicesPass;
use Phil\PodcastBundle\Infrastructure\DependencyInjection\PodcastServices;
use Symfony\Component\Config\Definition\Configurator\DefinitionConfigurator;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Kernel\AbstractBundle;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;

/**
 * A podcast: its episodes, a feed with the iTunes and the Podcasting 2.0 tags, chapters and transcripts, episodes for
 * the subscribers with a private feed each, and downloads counted without keeping an address.
 *
 * ```yaml
 * phil_podcast:
 *     private_feeds:
 *         keys: ['%env(PODCAST_FEED_KEY)%']
 * ```
 */
final class PhilPodcastBundle extends AbstractBundle
{
    #[Override]
    protected string $extensionAlias = 'phil_podcast';

    #[Override]
    public function configure(DefinitionConfigurator $definition): void
    {
        $definition->rootNode()
            ->children()
                ->booleanNode('enabled')
                    ->info("Registers the bundle's services.")
                    ->defaultTrue()
                ->end()
                ->scalarNode('entity_manager')
                    ->info('The Doctrine entity manager of the tables.')
                    ->cannotBeEmpty()
                    ->defaultValue('default')
                ->end()
                ->scalarNode('layout')
                    ->info('The template the pages extend, with the blocks "title", "head" and "content".')
                    ->cannotBeEmpty()
                    ->defaultValue('@PhilPodcast/layout.html.twig')
                ->end()
                ->integerNode('per_page')
                    ->info('How many episodes a page of a podcast lists.')
                    ->min(1)
                    ->max(100)
                    ->defaultValue(20)
                ->end()
                ->arrayNode('feed')
                    ->info('The feeds.')
                    ->addDefaultsIfNotSet()
                    ->children()
                        ->integerNode('items')->info('The most episodes a feed holds, the newest ones.')->min(1)->max(5000)->defaultValue(500)->end()
                        ->integerNode('max_age')->info('How long the caches keep a public feed, chapters and transcripts, in seconds.')->min(0)->max(86400)->defaultValue(300)->end()
                    ->end()
                ->end()
                ->arrayNode('audio')
                    ->info('The audio files the bundle keeps.')
                    ->addDefaultsIfNotSet()
                    ->children()
                        ->scalarNode('directory')
                            ->info('Where they are kept, outside the public directory.')
                            ->cannotBeEmpty()
                            ->defaultValue('%kernel.project_dir%/var/podcast/audio')
                        ->end()
                        ->integerNode('max_bytes')->info('The largest file, in bytes; PHP has its own limits.')->min(1048576)->max(4294967296)->defaultValue(524288000)->end()
                    ->end()
                ->end()
                ->scalarNode('subscribers')
                    ->info('The service, a SubscriberAccess, that says who hears the episodes for the subscribers; the voters on PHIL_PODCAST_LISTEN when null.')
                    ->defaultNull()
                ->end()
                ->arrayNode('private_feeds')
                    ->info('The private feeds of the subscribers; without a key, there are none.')
                    ->addDefaultsIfNotSet()
                    ->children()
                        ->arrayNode('keys')
                            ->info("The keys of the tokens' keyed hash, 32 bytes or more each: the first hashes, every key finds.")
                            ->scalarPrototype()->end()
                        ->end()
                        ->scalarNode('standing')
                            ->info('The service, a SubscriberStanding, that says whether the holder of a feed is still a subscriber.')
                            ->defaultNull()
                        ->end()
                    ->end()
                ->end()
                ->arrayNode('downloads')
                    ->info('The count of the downloads.')
                    ->addDefaultsIfNotSet()
                    ->children()
                        ->booleanNode('enabled')->info('Counts the downloads.')->defaultTrue()->end()
                        ->scalarNode('cache')
                            ->info('The cache pool that holds the salt of the day, shared by the servers and never backed up.')
                            ->cannotBeEmpty()
                            ->defaultValue('cache.app')
                        ->end()
                        ->scalarNode('crawlers')->info('The service, a CrawlerDetector, that tells the robots.')->defaultNull()->end()
                    ->end()
                ->end()
            ->end();
    }

    #[Override]
    public function build(ContainerBuilder $container): void
    {
        $container->addCompilerPass(new OptionalServicesPass());
    }

    #[Override]
    public function prependExtension(ContainerConfigurator $container, ContainerBuilder $builder): void
    {
        if ($builder->hasExtension('doctrine')) {
            $container->extension('doctrine', ['orm' => ['mappings' => ['PhilPodcastBundle' => [
                'type' => 'attribute',
                'is_bundle' => false,
                'dir' => __DIR__.'/Domain/Model',
                'prefix' => 'Phil\PodcastBundle\Domain\Model',
            ]]]]);
        }
    }

    /**
     * @param array<array-key, mixed> $config the configuration, processed by the tree above
     */
    #[Override]
    public function loadExtension(array $config, ContainerConfigurator $container, ContainerBuilder $builder): void
    {
        /** @var array{enabled: bool, entity_manager: string, layout: string, per_page: int, feed: array{items: int, max_age: int}, audio: array{directory: string, max_bytes: int}, subscribers: ?string, private_feeds: array{keys: list<string>, standing: ?string}, downloads: array{enabled: bool, cache: string, crawlers: ?string}} $config */
        $builder->setParameter('phil_podcast.enabled', $config['enabled']);

        if ($config['enabled']) {
            PodcastServices::register($builder, $config);
        }
    }
}
