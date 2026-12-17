<?php

declare(strict_types=1);

namespace Phil\SitemapBundle\Infrastructure\DependencyInjection;

use Phil\Sitemap\Sitemap;
use Phil\Sitemap\UrlProvider;
use Phil\SitemapBundle\Contract\ImageVisibility;
use Phil\SitemapBundle\Infrastructure\Console\DumpSitemapsCommand;
use Phil\SitemapBundle\Infrastructure\Http\RobotsController;
use Phil\SitemapBundle\Infrastructure\Http\SitemapController;
use Phil\SitemapBundle\Infrastructure\Routing\RouteUrlProvider;
use Phil\SitemapBundle\Infrastructure\Sitemaps;
use Symfony\Component\AssetMapper\Compressor\CompressorInterface;
use Symfony\Component\Clock\Clock;
use Symfony\Component\DependencyInjection\Argument\TaggedIteratorArgument;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\DependencyInjection\Reference;

/**
 * The services of the sitemap: the providers, tagged — the routes' own first —, the image visibilities, the builder,
 * the controllers of the sitemap and of robots.txt, and the dump command.
 *
 * @phpstan-type SitemapConfig array{default_section: string, items_by_set: int, bytes_by_set: int, dump_directory: string, cache_max_age: int, route_options: bool, robots: array{groups: list<array{user_agents: list<string>, allow: list<string>, disallow: list<string>}>}, defaults: array{priority: ?float, changefreq: ?string, lastmod: ?string}, allow_localhost: bool, precompress: bool}
 */
final class SitemapServices
{
    public const string PROVIDER_TAG = 'phil_sitemap.url_provider';

    public const string IMAGE_VISIBILITY_TAG = 'phil_sitemap.image_visibility';

    public const int MAX_PER_FILE = Sitemap::MAX_PER_FILE;

    /** @var list<string> */
    public const array CHANGE_FREQUENCIES = ['always', 'hourly', 'daily', 'weekly', 'monthly', 'yearly', 'never'];

    /**
     * @param SitemapConfig $config
     */
    public static function register(ContainerBuilder $container, array $config): void
    {
        // The providers of the application read it too, to make their pages on localhost in development.
        $container->setParameter('phil_sitemap.allow_localhost', $config['allow_localhost']);

        // The pages of the routes come first: every provider of the application runs after them. The constraint is
        // ignored when `route_options` is off and no route provider is registered.
        $container->registerForAutoconfiguration(UrlProvider::class)->addTag(self::PROVIDER_TAG, ['after' => RouteUrlProvider::class]);
        $container->registerForAutoconfiguration(ImageVisibility::class)->addTag(self::IMAGE_VISIBILITY_TAG);

        if ($config['route_options']) {
            // Read once, as the container is built: the "now" of a route's lastmod stays put until the next deployment.
            $builtAt = Clock::get()->now()->getTimestamp();
            $container->register(RouteUrlProvider::class, RouteUrlProvider::class)
                ->setArguments([new Reference('router'), new Reference('clock'), $builtAt, $config['default_section'], $config['defaults'], $config['allow_localhost']])
                ->addTag(self::PROVIDER_TAG);
        }

        $container->register(Sitemaps::class, Sitemaps::class)
            ->setArguments([new TaggedIteratorArgument(self::PROVIDER_TAG), new Reference('event_dispatcher', ContainerInterface::NULL_ON_INVALID_REFERENCE), new TaggedIteratorArgument(self::IMAGE_VISIBILITY_TAG)])
            ->setPublic(true);

        $container->register(SitemapController::class, SitemapController::class)
            ->setArguments([new Reference(Sitemaps::class), new Reference('router'), $config['items_by_set'], $config['cache_max_age'], $config['allow_localhost'], $config['bytes_by_set']])
            ->setPublic(true)
            ->addTag('controller.service_arguments');

        $container->register(RobotsController::class, RobotsController::class)
            ->setArguments([new Reference('router'), $config['robots']['groups'], $config['cache_max_age']])
            ->setPublic(true)
            ->addTag('controller.service_arguments');

        $container->register(DumpSitemapsCommand::class, DumpSitemapsCommand::class)
            ->setArguments([new Reference(Sitemaps::class), new Reference('router.request_context'), $config['dump_directory'], $config['items_by_set'], $config['allow_localhost'], $config['precompress'] ? new Reference(CompressorInterface::class) : null, $config['bytes_by_set']])
            ->addTag('console.command');
    }
}
