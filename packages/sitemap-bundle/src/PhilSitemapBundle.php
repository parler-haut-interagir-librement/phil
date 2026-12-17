<?php

declare(strict_types=1);

namespace Phil\SitemapBundle;

use DateTimeImmutable;
use Exception;
use Override;
use Phil\Sitemap\InvalidSitemap;
use Phil\Sitemap\Sitemap;
use Phil\SitemapBundle\Infrastructure\DependencyInjection\SitemapServices;
use Symfony\Component\Config\Definition\Builder\ArrayNodeDefinition;
use Symfony\Component\Config\Definition\Configurator\DefinitionConfigurator;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Kernel\AbstractBundle;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;

/**
 * `phil/sitemap` in a Symfony application: the pages of the routes that carry a `sitemap` option and of every
 * `UrlProvider`, served as `/sitemap.xml` and its files, or written with `phil:sitemap:dump`.
 */
final class PhilSitemapBundle extends AbstractBundle
{
    #[Override]
    protected string $extensionAlias = 'phil_sitemap';

    #[Override]
    public function configure(DefinitionConfigurator $definition): void
    {
        $definition->rootNode()
            ->children()
                ->scalarNode('default_section')
                    ->info('The section of a route whose sitemap option names none.')
                    ->defaultValue('default')
                    ->cannotBeEmpty()
                    ->validate()
                        ->ifTrue(static fn (mixed $section): bool => !self::isSection($section))
                        ->thenInvalid('%s is not a section: 1 to 64 lowercase letters, digits, hyphens or underscores, starting with a letter or a digit, not ending in an underscore and digits.')
                    ->end()
                ->end()
                ->integerNode('items_by_set')
                    ->info('The most pages a file holds; a section with more is cut into numbered parts.')
                    ->defaultValue(SitemapServices::MAX_PER_FILE)
                    ->min(1)
                    ->max(SitemapServices::MAX_PER_FILE)
                ->end()
                ->integerNode('bytes_by_set')
                    ->info('The most bytes of XML a file holds, uncompressed; a section with more is cut into numbered parts.')
                    ->defaultValue(Sitemap::MAX_BYTES)
                    ->min(1)
                    ->max(Sitemap::MAX_BYTES)
                ->end()
                ->scalarNode('dump_directory')
                    ->info('Where phil:sitemap:dump writes the files when no directory is given.')
                    ->defaultValue('%kernel.project_dir%/public')
                    ->cannotBeEmpty()
                ->end()
                ->integerNode('cache_max_age')
                    ->info('The seconds a served sitemap may be kept by browsers and shared caches; 0 keeps it in none.')
                    ->defaultValue(3600)
                    ->min(0)
                ->end()
                ->booleanNode('allow_localhost')
                    ->info('Whether pages may be on localhost or under .localhost: true in development and tests only.')
                    ->defaultFalse()
                ->end()
                ->booleanNode('precompress')
                    ->info('Whether phil:sitemap:dump also writes each XML file compressed by the CompressorInterface of symfony/asset-mapper, for a web server that serves precompressed files.')
                    ->defaultFalse()
                ->end()
                ->booleanNode('route_options')
                    ->info('Whether the routes that carry a sitemap option make pages.')
                    ->defaultTrue()
                ->end()
                ->arrayNode('robots')
                    ->info('/robots.txt, served by the routes of config/robots.php: its groups, followed by the Sitemap line of the host asked.')
                    ->addDefaultsIfNotSet()
                    ->children()
                        ->arrayNode('groups')
                            ->info('Each group: its user agents, then the paths it allows and disallows. None allows everything.')
                            ->arrayPrototype()
                                ->children()
                                    ->arrayNode('user_agents')
                                        ->requiresAtLeastOneElement()
                                        ->scalarPrototype()
                                            ->validate()
                                                ->ifTrue(static fn (mixed $userAgent): bool => !\is_string($userAgent) || 1 !== preg_match('/^(?:\*|[A-Za-z_-]+)$/D', $userAgent))
                                                ->thenInvalid('A user agent is "*" or a product token of letters, hyphens and underscores (RFC 9309); %s is not.')
                                            ->end()
                                        ->end()
                                    ->end()
                                    ->append($this->paths('allow'))
                                    ->append($this->paths('disallow'))
                                ->end()
                            ->end()
                        ->end()
                    ->end()
                ->end()
                ->arrayNode('defaults')
                    ->info("What a route's sitemap option falls back on.")
                    ->addDefaultsIfNotSet()
                    ->children()
                        ->floatNode('priority')
                            ->info('0.0 to 1.0, in steps of 0.1.')
                            ->defaultNull()
                            ->min(0.0)
                            ->max(1.0)
                            ->validate()
                                ->ifTrue(static fn (mixed $priority): bool => \is_float($priority) && round($priority, 1) !== $priority)
                                ->thenInvalid('A priority is 0.0 to 1.0, in steps of 0.1; %s is not.')
                            ->end()
                        ->end()
                        ->enumNode('changefreq')->values([null, ...SitemapServices::CHANGE_FREQUENCIES])->defaultNull()->end()
                        ->scalarNode('lastmod')
                            ->info('"now", or a date.')
                            ->defaultNull()
                            ->validate()
                                ->ifTrue(static fn (mixed $lastmod): bool => null !== $lastmod && !self::isLastModified($lastmod))
                                ->thenInvalid('A lastmod is "now" or a date; %s is not.')
                            ->end()
                        ->end()
                    ->end()
                ->end()
            ->end();
    }

    /**
     * The paths of a robots.txt rule: each on one line, from the root or a wildcard, so that no value adds a line of
     * its own to the file.
     */
    private function paths(string $rule): ArrayNodeDefinition
    {
        return new ArrayNodeDefinition($rule)
            ->scalarPrototype()
                ->validate()
                    ->ifTrue(static fn (mixed $path): bool => !\is_string($path) || 1 !== preg_match('/^[\/*][^\x00-\x1F\x7F]*$/uD', $path))
                    ->thenInvalid('A robots.txt path starts with "/" or "*" and holds no control character; %s does not.')
                ->end()
            ->end();
    }

    private static function isSection(mixed $section): bool
    {
        try {
            return \is_string($section) && $section === Sitemap::checkSection($section);
        } catch (InvalidSitemap) {
            return false;
        }
    }

    /**
     * Whether a default `lastmod` is one `RouteUrlProvider` reads: "now", or a date PHP parses.
     */
    private static function isLastModified(mixed $lastmod): bool
    {
        if (!\is_string($lastmod)) {
            return false;
        }

        try {
            new DateTimeImmutable($lastmod);
        } catch (Exception) {
            return false;
        }

        return true;
    }

    /**
     * @param array<array-key, mixed> $config
     */
    #[Override]
    public function loadExtension(array $config, ContainerConfigurator $container, ContainerBuilder $builder): void
    {
        /** @var array{default_section: string, items_by_set: int, bytes_by_set: int, dump_directory: string, cache_max_age: int, route_options: bool, robots: array{groups: list<array{user_agents: list<string>, allow: list<string>, disallow: list<string>}>}, defaults: array{priority: ?float, changefreq: ?string, lastmod: ?string}, allow_localhost: bool, precompress: bool} $config */
        SitemapServices::register($builder, $config);
    }
}
