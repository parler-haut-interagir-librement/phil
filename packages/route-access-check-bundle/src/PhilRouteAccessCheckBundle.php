<?php

declare(strict_types=1);

namespace Phil\RouteAccessCheckBundle;

use Override;
use Phil\RouteAccessCheck\Contract\AccessRuleDetector;
use Phil\RouteAccessCheck\Contract\ReportFormatter;
use Phil\RouteAccessCheck\Contract\RouteCollectionReview;
use Phil\RouteAccessCheck\ControllerLocator;
use Phil\RouteAccessCheck\Detector\PublicRouteDetector;
use Phil\RouteAccessCheck\Detector\SecurityAttributeDetector;
use Phil\RouteAccessCheck\Detector\SecurityConfigDetector;
use Phil\RouteAccessCheck\Format\GitHubFormatter;
use Phil\RouteAccessCheck\Format\JsonFormatter;
use Phil\RouteAccessCheck\Format\JunitFormatter;
use Phil\RouteAccessCheck\Format\TextFormatter;
use Phil\RouteAccessCheck\IgnoreList;
use Phil\RouteAccessCheck\Production\ProductionReview;
use Phil\RouteAccessCheck\Production\ProductionSettings;
use Phil\RouteAccessCheck\RouteAccessChecker;
use Phil\RouteAccessCheck\RouteReader;
use Phil\RouteAccessCheck\Security\SecurityMap;
use Phil\RouteAccessCheckBundle\Infrastructure\Console\CheckRouteAccessCommand;
use Phil\RouteAccessCheckBundle\Infrastructure\DependencyInjection\ProductionReviewPass;
use Phil\RouteAccessCheckBundle\Infrastructure\DependencyInjection\ProductionSettingsFactory;
use Phil\RouteAccessCheckBundle\Infrastructure\DependencyInjection\SecurityMapPass;
use Symfony\Component\Config\Definition\Configurator\DefinitionConfigurator;
use Symfony\Component\DependencyInjection\Argument\TaggedIteratorArgument;
use Symfony\Component\DependencyInjection\Compiler\PassConfig;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Kernel\AbstractBundle;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;
use Symfony\Component\DependencyInjection\Reference;

/**
 * The route access check as a console command of the application, `phil:route-access:check`, over its router and the
 * firewalls and access_control entries of its security configuration:
 *
 * ```yaml
 * phil_route_access_check:
 *     baseline: '%kernel.project_dir%/route-access-baseline.json'
 *     ignore:
 *         paths: [/_profiler, /_wdt, /_error, /.well-known/, /healthz]
 * ```
 *
 * A dev and CI tool: it registers its services only in the environments of `environments`, `dev` and `test` by
 * default, and nothing in any other — no listener, no runtime cost. Detectors, reviews and formats of the application's
 * own are added by implementing AccessRuleDetector, RouteCollectionReview or ReportFormatter, autoconfigured.
 *
 * In an environment of `production.environments`, `prod` by default, the check also reviews what the deployment
 * exposes — debug mode, profiler, source maps, API documentation, trusted proxies —: list it in `environments` too, and
 * run the command in CI as production runs, `APP_ENV=prod APP_DEBUG=0`.
 */
final class PhilRouteAccessCheckBundle extends AbstractBundle
{
    public const string DETECTOR_TAG = 'phil_route_access_check.detector';

    public const string FORMATTER_TAG = 'phil_route_access_check.formatter';

    public const string REVIEW_TAG = 'phil_route_access_check.review';

    public const string SECURITY_MAP = SecurityMapPass::SECURITY_MAP;

    public const string CONTROLLER_CLASSES = SecurityMapPass::CONTROLLER_CLASSES;

    #[Override]
    protected string $extensionAlias = 'phil_route_access_check';

    #[Override]
    public function configure(DefinitionConfigurator $definition): void
    {
        $definition->rootNode()
            ->children()
                ->arrayNode('environments')
                    ->info('The kernel environments in which the check is registered; in the others, the bundle registers nothing.')
                    ->scalarPrototype()->cannotBeEmpty()->end()
                    ->defaultValue(['dev', 'test'])
                ->end()
                ->scalarNode('baseline')
                    ->info('The baseline file whose failures are tolerated, such as "%kernel.project_dir%/route-access-baseline.json"; null, none.')
                    ->defaultNull()
                ->end()
                ->scalarNode('public_option')
                    ->info('The route option that declares a route public, set to true or to the reason.')
                    ->defaultValue(PublicRouteDetector::DEFAULT_OPTION)
                    ->cannotBeEmpty()
                ->end()
                ->arrayNode('attributes')
                    ->info('The attribute classes read as access checks on the controllers, with the arguments of #[IsGranted].')
                    ->scalarPrototype()->cannotBeEmpty()->end()
                    ->defaultValue([SecurityAttributeDetector::IS_GRANTED])
                ->end()
                ->arrayNode('production')
                    ->info('The review of what a production deployment exposes, beyond the access rules.')
                    ->addDefaultsIfNotSet()
                    ->children()
                        ->arrayNode('environments')
                            ->info('The kernel environments, among those of environments, in which the review runs.')
                            ->scalarPrototype()->cannotBeEmpty()->end()
                            ->defaultValue(['prod'])
                        ->end()
                        ->scalarNode('public_directory')
                            ->info('The directory the web server serves, searched for source maps; null, none.')
                            ->defaultValue('%kernel.project_dir%/public')
                        ->end()
                        ->arrayNode('api_documentation_paths')
                            ->info('The path prefixes of an API documentation; a list given replaces its default.')
                            ->scalarPrototype()->cannotBeEmpty()->end()
                            ->defaultValue(ProductionReview::API_DOCUMENTATION_PATHS)
                        ->end()
                    ->end()
                ->end()
                ->arrayNode('ignore')
                    ->info('The routes left aside, by name or path prefix; a list given replaces its default.')
                    ->addDefaultsIfNotSet()
                    ->children()
                        ->arrayNode('route_names')
                            ->scalarPrototype()->cannotBeEmpty()->end()
                            ->defaultValue(IgnoreList::FRAMEWORK_ROUTE_NAMES)
                        ->end()
                        ->arrayNode('paths')
                            ->scalarPrototype()->cannotBeEmpty()->end()
                            ->defaultValue(IgnoreList::FRAMEWORK_PATHS)
                        ->end()
                    ->end()
                ->end()
            ->end();
    }

    #[Override]
    public function build(ContainerBuilder $container): void
    {
        $container->addCompilerPass(new SecurityMapPass(), PassConfig::TYPE_BEFORE_OPTIMIZATION);
        $container->addCompilerPass(new ProductionReviewPass(), PassConfig::TYPE_BEFORE_OPTIMIZATION);
    }

    /**
     * @param array<array-key, mixed> $config
     */
    #[Override]
    public function loadExtension(array $config, ContainerConfigurator $container, ContainerBuilder $builder): void
    {
        /** @var array{environments: list<string>, baseline: ?string, public_option: string, attributes: list<string>, production: array{environments: list<string>, public_directory: ?string, api_documentation_paths: list<string>}, ignore: array{route_names: list<string>, paths: list<string>}} $config */
        $environment = $builder->hasParameter('kernel.environment') ? $builder->getParameter('kernel.environment') : null;

        if (!\in_array($environment, $config['environments'], true)) {
            return;
        }

        $builder->registerForAutoconfiguration(AccessRuleDetector::class)->addTag(self::DETECTOR_TAG);
        $builder->registerForAutoconfiguration(ReportFormatter::class)->addTag(self::FORMATTER_TAG);
        $builder->registerForAutoconfiguration(RouteCollectionReview::class)->addTag(self::REVIEW_TAG);
        $builder->setParameter(self::SECURITY_MAP, []);
        $builder->setParameter(self::CONTROLLER_CLASSES, []);

        $services = $container->services();
        $services->set(SecurityMap::class)->factory(SecurityMap::fromArray(...))->args(['%'.self::SECURITY_MAP.'%']);
        $services->set(ControllerLocator::class)->args(['%'.self::CONTROLLER_CLASSES.'%']);
        $services->set(RouteReader::class)->args([new Reference(ControllerLocator::class)]);
        $services->set(IgnoreList::class)->args([$config['ignore']['route_names'], $config['ignore']['paths']]);

        $services->set(SecurityAttributeDetector::class)->args([$config['attributes']])->tag(self::DETECTOR_TAG);
        $services->set(PublicRouteDetector::class)->args([$config['public_option']])->tag(self::DETECTOR_TAG);
        $services->set(SecurityConfigDetector::class)->args([new Reference(SecurityMap::class)])->tag(self::DETECTOR_TAG);

        $services->set(TextFormatter::class)->tag(self::FORMATTER_TAG);
        $services->set(JsonFormatter::class)->tag(self::FORMATTER_TAG);
        $services->set(GitHubFormatter::class)->args(['%kernel.project_dir%'])->tag(self::FORMATTER_TAG);
        $services->set(JunitFormatter::class)->tag(self::FORMATTER_TAG);

        if (\in_array($environment, $config['production']['environments'], true)) {
            // The profiler and the trusted proxies are known once FrameworkBundle is loaded: ProductionReviewPass sets them.
            $services->set(ProductionSettings::class)
                ->factory(ProductionSettingsFactory::create(...))
                ->args(['%kernel.debug%', false, '', $config['production']['public_directory']]);
            $services->set(ProductionReview::class)
                ->args([new Reference(ProductionSettings::class), $config['production']['api_documentation_paths']])
                ->tag(self::REVIEW_TAG);
        }

        $services->set(RouteAccessChecker::class)
            ->args([new TaggedIteratorArgument(self::DETECTOR_TAG), new Reference(IgnoreList::class), new Reference(RouteReader::class), new TaggedIteratorArgument(self::REVIEW_TAG)]);

        $services->set(CheckRouteAccessCommand::class)
            ->args([new Reference(RouteAccessChecker::class), new Reference('router'), new TaggedIteratorArgument(self::FORMATTER_TAG), $config['baseline']])
            ->tag('console.command');
    }
}
