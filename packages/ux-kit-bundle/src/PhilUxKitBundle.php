<?php

declare(strict_types=1);

namespace Phil\UxKitBundle;

use DateTimeZone;
use Liip\ImagineBundle\Imagine\Cache\CacheManager;
use LogicException;
use Override;
use Phil\Almanac\Almanac;
use Phil\StructuredData\Contract\NodeCollector;
use Phil\StructuredData\Type\ImageObject;
use Phil\UxKitBundle\Application\CelebrationMessages;
use Phil\UxKitBundle\Application\CelebrationStream;
use Phil\UxKitBundle\Application\Contract\PicturePropsProvider;
use Phil\UxKitBundle\Application\Festivities;
use Phil\UxKitBundle\Application\ImageMigration;
use Phil\UxKitBundle\Application\ImageOrigin;
use Phil\UxKitBundle\Application\ImageTextCheck;
use Phil\UxKitBundle\Application\PictureProps;
use Phil\UxKitBundle\Application\Quantities;
use Phil\UxKitBundle\Application\RecipeNames;
use Phil\UxKitBundle\Application\Showcase\RecipeCatalog;
use Phil\UxKitBundle\Application\TermHighlighter;
use Phil\UxKitBundle\Infrastructure\Console\MigrateImagesCommand;
use Phil\UxKitBundle\Infrastructure\DependencyInjection\ImageFiltersPass;
use Phil\UxKitBundle\Infrastructure\DependencyInjection\KitSubdirectoryPass;
use Phil\UxKitBundle\Infrastructure\DependencyInjection\RequiredRecipesPass;
use Phil\UxKitBundle\Infrastructure\LiipImagine\ImageFilters;
use Phil\UxKitBundle\Infrastructure\Showcase\ExampleRenderer;
use Phil\UxKitBundle\Infrastructure\Showcase\ShowcaseController;
use Phil\UxKitBundle\Infrastructure\StructuredData\ImageJsonLd;
use Phil\UxKitBundle\Infrastructure\Twig\CelebrationExtension;
use Phil\UxKitBundle\Infrastructure\Twig\ImageExtension;
use Phil\UxKitBundle\Infrastructure\Twig\KitExtension;
use Phil\UxKitBundle\Infrastructure\Twig\RequiredRecipes;
use Phil\UxKitBundle\Infrastructure\Twig\SeasonalDecorExtension;
use Phil\UxKitBundle\Infrastructure\Twig\TextExtension;
use Phil\UxKitBundle\Infrastructure\UxImage\UxImageProps;
use Symfony\Component\Config\Definition\Configurator\DefinitionConfigurator;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\DependencyInjection\Argument\TaggedIteratorArgument;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Kernel\AbstractBundle;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;
use Symfony\Component\DependencyInjection\Loader\Configurator\ReferenceConfigurator;
use Symfony\Component\DependencyInjection\Loader\Configurator\ServicesConfigurator;
use Symfony\Component\Yaml\Yaml;
use Symfony\UX\Image\Renderer\ImageRendererInterface;

/**
 * The PHP the recipes of the kit call from Twig: `image_origin()`, which keeps the images of other hosts off the page
 * unless their host is listed, `image_sources()`, which reads the files of an image among the assets, `image_check()`,
 * which warns in development of a text alternative or a size left wrong, and the bridges of the images:
 * `image_filters()` to the filter sets of LiipImagine, `ux_image_props()` to the engine of Symfony UX Image,
 * `picture_props()` to the services tagged `phil_ux_kit.picture_props`, and `image_json_ld()` to phil/structured-data,
 * each when it is installed; and
 * `celebrate()`, the Turbo Stream that plays a celebration from the server, with `celebration_messages()`, the words it
 * says in turn; and `seasonal_decor()`, the holiday of the day and its decor, from the rules of phil/almanac in the
 * configuration, when the seasonal decor is on; and the filters of numbers and texts, `signed`, `value_change`,
 * `number_compact`, `bytes`, `duration_long` and `highlight_terms`; and `phil_ux_kit()`, the name of a component in the
 * application, with a warning for the recipes the bundles declare and the application has not installed. With the
 * Console component, `phil:ux-kit:migrate-images` proposes the image recipes in place of the images written by hand.
 * The showcase, the pages of the recipes with their examples, is off until the configuration turns it on.
 */
final class PhilUxKitBundle extends AbstractBundle
{
    #[Override]
    protected string $extensionAlias = 'phil_ux_kit';

    /** The tag of the services that give the props of a picture for an object. */
    public const string PICTURE_PROPS_TAG = 'phil_ux_kit.picture_props';

    /** The recipes the pages of the showcase call, with those they depend on. */
    private const array SHOWCASE_RECIPES = ['badge', 'breadcrumb', 'collapsible', 'copy-button', 'playground', 'preview', 'scroll-area', 'skip-link'];

    #[Override]
    public function build(ContainerBuilder $container): void
    {
        $container->addCompilerPass(new ImageFiltersPass());
        $container->addCompilerPass(new KitSubdirectoryPass());
        $container->addCompilerPass(new RequiredRecipesPass());
    }

    #[Override]
    public function configure(DefinitionConfigurator $definition): void
    {
        $definition->rootNode()
            ->children()
                ->arrayNode('components')
                    ->addDefaultsIfNotSet()
                    ->children()
                        ->scalarNode('subdirectory')
                            ->info('The subdirectory of the components directory the recipes are installed in, "ui" for "<twig:ui:Button>". When null, that of the UX Toolkit, which production often leaves out: say it there. An empty text is the directory itself.')
                            ->defaultNull()
                        ->end()
                    ->end()
                ->end()
                ->arrayNode('recipes')
                    ->addDefaultsIfNotSet()
                    ->children()
                        ->booleanNode('check')
                            ->info('Whether the recipes the bundles declare and the application has not installed are logged as a warning when the container is built. Turn it off when classes stand in for the templates of the recipes.')
                            ->defaultTrue()
                        ->end()
                    ->end()
                ->end()
                ->arrayNode('image')
                    ->addDefaultsIfNotSet()
                    ->children()
                        ->arrayNode('hosts')
                            ->info('The hosts whose images a page may show, those under each included; every other host is refused.')
                            ->scalarPrototype()->cannotBeEmpty()->end()
                            ->defaultValue([])
                        ->end()
                        ->booleanNode('allow_localhost')
                            ->info('Whether localhost and the names under .localhost are hosts: true in development only.')
                            ->defaultFalse()
                        ->end()
                        ->booleanNode('check')
                            ->info('Whether a text alternative that is the name of the file or says only "image", and a missing width or height, are logged as warnings: in debug when null.')
                            ->defaultNull()
                        ->end()
                    ->end()
                ->end()
                ->arrayNode('seasonal')
                    ->info('The seasonal decor: the holidays, each a rule of phil/almanac, and the decor drawn on their days; off by default.')
                    ->addDefaultsIfNotSet()
                    ->children()
                        ->booleanNode('enabled')
                            ->info('Whether seasonal_decor() gives the holiday of the day; it gives none while this is false. Needs phil/almanac.')
                            ->defaultFalse()
                        ->end()
                        ->scalarNode('time_zone')
                            ->info('The time zone the days of the holidays are counted in; that of PHP when null.')
                            ->defaultNull()
                        ->end()
                        ->arrayNode('holidays')
                            ->info('The holidays by key, in the order a day that falls in two chooses, a sober one first; these replace the default ones.')
                            ->useAttributeAsKey('key')
                            ->arrayPrototype()
                                ->children()
                                    ->scalarNode('title')->isRequired()->cannotBeEmpty()->end()
                                    ->scalarNode('rule')->info('The rule of its first day, read by phil/almanac: "10-31 - 6 days", "easter", "2nd monday of october"…')->isRequired()->cannotBeEmpty()->end()
                                    ->scalarNode('until')->info('A rule of its last day, in place of days.')->defaultNull()->end()
                                    ->integerNode('days')->info('How many days it lasts.')->min(1)->max(366)->defaultValue(1)->end()
                                    ->enumNode('decor')->values(Festivities::DECORS)->isRequired()->end()
                                    ->booleanNode('sober')->info('Whether it is a day of remembrance, chosen before any other; true for the poppy when null.')->defaultNull()->end()
                                ->end()
                            ->end()
                            ->defaultValue(Festivities::DEFAULTS)
                        ->end()
                    ->end()
                ->end()
                ->arrayNode('showcase')
                    ->info('The showcase, the pages of the recipes with their examples rendered; off by default. Its routes are in @PhilUxKitBundle/config/routes.php.')
                    ->addDefaultsIfNotSet()
                    ->children()
                        ->booleanNode('enabled')
                            ->info('Whether the pages exist: no service is registered while this is false.')
                            ->defaultFalse()
                        ->end()
                        ->scalarNode('directory')
                            ->info('The directory of the kit shown, one directory per recipe, all of them installed; this kit when null.')
                            ->defaultNull()
                        ->end()
                        ->scalarNode('translations_directory')
                            ->info('The directory of the translations of the recipes the kit does not have: "button.fr.md", a README, and "button.fr.yaml", the descriptions of its props by name. Needs symfony/yaml.')
                            ->defaultNull()
                        ->end()
                        ->scalarNode('translation_domain')
                            ->info('The domain the texts of the examples are translated in, where they call the filter "trans" alone; the default domain when null.')
                            ->defaultNull()
                        ->end()
                        ->arrayNode('left_out_lines')
                            ->info('The lines of the examples not to render, by recipe, for a file the site does not have; the code shown keeps them.')
                            ->useAttributeAsKey('recipe')
                            ->normalizeKeys(false)
                            ->arrayPrototype()
                                ->scalarPrototype()->end()
                            ->end()
                        ->end()
                    ->end()
                ->end()
            ->end();
    }

    /**
     * @param array<array-key, mixed> $config
     */
    #[Override]
    public function loadExtension(array $config, ContainerConfigurator $container, ContainerBuilder $builder): void
    {
        $image = \is_array($config['image'] ?? null) ? $config['image'] : [];
        $hosts = \is_array($image['hosts'] ?? null) ? array_values(array_filter($image['hosts'], is_string(...))) : [];

        $check = $image['check'] ?? $builder->getParameter('kernel.debug');

        $allowLocalhost = true === ($image['allow_localhost'] ?? false);

        $builder->registerForAutoconfiguration(PicturePropsProvider::class)->addTag(self::PICTURE_PROPS_TAG);

        $services = $container->services();
        $this->loadRecipes($config, $services);
        $services->set(ImageOrigin::class)
            ->args([$hosts, $allowLocalhost]);
        $services->set(ImageTextCheck::class);
        $services->set(PictureProps::class)
            ->args([new TaggedIteratorArgument(self::PICTURE_PROPS_TAG)]);

        if (class_exists(Command::class)) {
            $services->set(ImageMigration::class);
            $services->set(MigrateImagesCommand::class)
                ->args([new ReferenceConfigurator(ImageMigration::class), '%kernel.project_dir%'])
                ->tag('console.command');
        }

        if (class_exists(CacheManager::class)) {
            $services->set(ImageFilters::class)
                ->args([new ReferenceConfigurator('liip_imagine.cache.manager'), new ReferenceConfigurator('liip_imagine.filter.configuration')]);
        }

        if (interface_exists(ImageRendererInterface::class)) {
            $services->set(UxImageProps::class)
                ->args([new ReferenceConfigurator('ux_image.renderer')]);
        }

        if (class_exists(ImageObject::class)) {
            $services->set(ImageJsonLd::class)
                ->args([
                    new ReferenceConfigurator('url_helper')->nullOnInvalid(),
                    $allowLocalhost,
                    new ReferenceConfigurator(NodeCollector::class)->nullOnInvalid(),
                ]);
        }

        $services->set(ImageExtension::class)
            ->args([
                new ReferenceConfigurator(ImageOrigin::class),
                new ReferenceConfigurator('request_stack')->nullOnInvalid(),
                new ReferenceConfigurator('asset_mapper')->nullOnInvalid(),
                true === $check ? new ReferenceConfigurator(ImageTextCheck::class) : null,
                true === $check ? new ReferenceConfigurator('logger')->nullOnInvalid() : null,
                new ReferenceConfigurator(ImageFilters::class)->nullOnInvalid(),
                new ReferenceConfigurator(PictureProps::class),
                new ReferenceConfigurator(ImageJsonLd::class)->nullOnInvalid(),
                new ReferenceConfigurator(UxImageProps::class)->nullOnInvalid(),
            ])
            ->tag('twig.attribute_extension')
            ->tag('twig.runtime')
            ->tag('monolog.logger', ['channel' => 'phil_ux_kit']);

        $services->set(CelebrationStream::class);
        $services->set(CelebrationMessages::class);
        $services->set(CelebrationExtension::class)
            ->args([
                new ReferenceConfigurator(CelebrationStream::class),
                new ReferenceConfigurator(CelebrationMessages::class),
                new ReferenceConfigurator('request_stack')->nullOnInvalid(),
            ])
            ->tag('twig.attribute_extension')
            ->tag('twig.runtime');

        $services->set(Quantities::class);
        $services->set(TermHighlighter::class);
        $services->set(TextExtension::class)
            ->args([
                new ReferenceConfigurator(Quantities::class),
                new ReferenceConfigurator(TermHighlighter::class),
                new ReferenceConfigurator('translator')->nullOnInvalid(),
            ])
            ->tag('twig.attribute_extension')
            ->tag('twig.runtime');

        $this->loadSeasonal(\is_array($config['seasonal'] ?? null) ? $config['seasonal'] : [], $container);
        $this->loadShowcase(\is_array($config['showcase'] ?? null) ? $config['showcase'] : [], $services);
    }

    /**
     * `phil_ux_kit()`, and the check of the recipes the bundles declare.
     *
     * @param array<array-key, mixed> $config
     */
    private function loadRecipes(array $config, ServicesConfigurator $services): void
    {
        $components = \is_array($config['components'] ?? null) ? $config['components'] : [];
        $recipes = \is_array($config['recipes'] ?? null) ? $config['recipes'] : [];
        $showcase = \is_array($config['showcase'] ?? null) ? $config['showcase'] : [];

        $services->set(RecipeNames::class)
            ->args([$components['subdirectory'] ?? null]);
        $services->set(KitExtension::class)
            ->args([new ReferenceConfigurator(RecipeNames::class)])
            ->tag('twig.attribute_extension')
            ->tag('twig.runtime');

        if (true === ($recipes['check'] ?? true)) {
            $services->set(RequiredRecipes::class)
                ->args([
                    true === ($showcase['enabled'] ?? false) ? array_fill_keys(self::SHOWCASE_RECIPES, ['phil/ux-kit-bundle']) : [],
                    \dirname(__DIR__),
                    new ReferenceConfigurator(RecipeNames::class),
                    new ReferenceConfigurator('ux.twig_component.component_template_finder')->nullOnInvalid(),
                    new ReferenceConfigurator('logger')->nullOnInvalid(),
                ])
                ->tag('kernel.cache_warmer')
                ->tag('monolog.logger', ['channel' => 'phil_ux_kit']);
        }
    }

    /**
     * `seasonal_decor()`, and the holidays it reads when the seasonal decor is on.
     *
     * @param array<array-key, mixed> $seasonal
     */
    private function loadSeasonal(array $seasonal, ContainerConfigurator $container): void
    {
        $zone = \is_string($seasonal['time_zone'] ?? null) ? $seasonal['time_zone'] : date_default_timezone_get();
        $services = $container->services();
        $services->set('phil_ux_kit.seasonal.time_zone', DateTimeZone::class)->args([$zone]);
        $enabled = true === ($seasonal['enabled'] ?? false);

        if ($enabled) {
            if (!class_exists(Almanac::class)) {
                throw new LogicException('The seasonal decor counts the days of its holidays with phil/almanac: composer require phil/almanac.');
            }

            $services->set(Festivities::class)
                ->args([$seasonal['holidays'] ?? Festivities::DEFAULTS, new ReferenceConfigurator('phil_ux_kit.seasonal.time_zone'), new ReferenceConfigurator('clock')->nullOnInvalid()]);
        }

        $services->set(SeasonalDecorExtension::class)
            ->args([$enabled ? new ReferenceConfigurator(Festivities::class) : null, new ReferenceConfigurator('phil_ux_kit.seasonal.time_zone')])
            ->tag('twig.attribute_extension')
            ->tag('twig.runtime');
    }

    /**
     * The pages of the recipes; no service while the showcase is off.
     *
     * @param array<array-key, mixed> $showcase
     */
    private function loadShowcase(array $showcase, ServicesConfigurator $services): void
    {
        if (true !== ($showcase['enabled'] ?? false)) {
            return;
        }

        $translations = $showcase['translations_directory'] ?? null;

        if (null !== $translations && !class_exists(Yaml::class)) {
            throw new LogicException('The showcase reads the translations of the props with symfony/yaml: composer require symfony/yaml.');
        }

        $services->set(RecipeCatalog::class)
            ->args([$showcase['directory'] ?? \dirname(__DIR__), $translations, $showcase['left_out_lines'] ?? []]);
        $services->set(ExampleRenderer::class)
            ->args([
                new ReferenceConfigurator('twig'),
                new ReferenceConfigurator(RecipeNames::class),
                $showcase['translation_domain'] ?? null,
                new ReferenceConfigurator('logger')->nullOnInvalid(),
            ])
            ->tag('monolog.logger', ['channel' => 'phil_ux_kit']);
        $services->set(ShowcaseController::class)
            ->args([new ReferenceConfigurator(RecipeCatalog::class), new ReferenceConfigurator(ExampleRenderer::class), new ReferenceConfigurator('twig')])
            ->tag('controller.service_arguments')
            ->public();
    }
}
