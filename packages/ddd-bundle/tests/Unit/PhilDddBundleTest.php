<?php

declare(strict_types=1);

namespace Phil\DddBundle\Tests\Unit;

use LogicException;
use Override;
use Phil\Ddd\Bus\CommandBus;
use Phil\Ddd\Bus\QueryBus;
use Phil\Ddd\Identifier\Identifier;
use Phil\DddBundle\Application\Attribute\AsCommandHandler;
use Phil\DddBundle\Application\Attribute\AsQueryHandler;
use Phil\DddBundle\Infrastructure\Doctrine\IdentifierTypesPass;
use Phil\DddBundle\Infrastructure\HttpKernel\IdentifierValueResolver;
use Phil\DddBundle\Infrastructure\Maker\MakeDddCommand;
use Phil\DddBundle\Infrastructure\Maker\MakeDddContext;
use Phil\DddBundle\Infrastructure\Maker\MakeDddEvent;
use Phil\DddBundle\Infrastructure\Maker\MakeDddIdentifier;
use Phil\DddBundle\Infrastructure\Maker\MakeDddQuery;
use Phil\DddBundle\Infrastructure\Messenger\MessengerCommandBus;
use Phil\DddBundle\Infrastructure\Messenger\MessengerQueryBus;
use Phil\DddBundle\Infrastructure\Serializer\IdentifierNormalizer;
use Phil\DddBundle\PhilDddBundle;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use ReflectionClass;
use stdClass;
use Symfony\Component\Config\Definition\Exception\InvalidConfigurationException;
use Symfony\Component\Config\Resource\FileExistenceResource;
use Symfony\Component\Config\Resource\GlobResource;
use Symfony\Component\Config\Resource\ResourceInterface;
use Symfony\Component\DependencyInjection\ChildDefinition;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Extension\Extension;
use Symfony\Component\DependencyInjection\Extension\PrependExtensionInterface;
use Symfony\Component\DependencyInjection\Reference;

/**
 * The wiring the bundle declares, read from an uncompiled `ContainerBuilder`: no kernel, no real Messenger.
 * That is what keeps this test in the unit suite, and therefore under mutation testing.
 */
#[CoversClass(PhilDddBundle::class)]
final class PhilDddBundleTest extends TestCase
{
    private const string PROJECT = __DIR__.'/Fixture/Project';

    private const string SOURCE = self::PROJECT.'/src';

    private const string DISPLAY = __DIR__.'/../Functional/Display/App';

    public function testTheDefaultCommandBusIsTheConventionalOne(): void
    {
        $container = $this->load([]);

        $this->assertBusArgument($container, MessengerCommandBus::class, 'command.bus');
        $this->assertHandlerTag($container, AsCommandHandler::class, 'command.bus');
    }

    /**
     * Off by default: a query handler is then a service called directly, and nothing can inject a query bus.
     *
     * @param array<string, null> $config
     */
    #[DataProvider('queryBusOff')]
    public function testWithoutAQueryBusNothingOfItIsWired(array $config): void
    {
        $container = $this->load($config);

        self::assertFalse($container->hasDefinition(MessengerQueryBus::class));
        self::assertFalse($container->hasAlias(QueryBus::class));
        self::assertArrayNotHasKey(AsQueryHandler::class, $container->getAttributeAutoconfigurators());
        self::assertArrayHasKey(AsCommandHandler::class, $container->getAttributeAutoconfigurators());
    }

    /**
     * @return iterable<string, array{array<string, null>}>
     */
    public static function queryBusOff(): iterable
    {
        yield 'by default' => [[]];
        yield 'set to null' => [['query_bus' => null]];
    }

    public function testNamingAQueryBusWiresIt(): void
    {
        $container = $this->load(['query_bus' => 'query.bus']);

        $this->assertBusArgument($container, MessengerQueryBus::class, 'query.bus');
        $this->assertHandlerTag($container, AsQueryHandler::class, 'query.bus');
        self::assertSame(MessengerQueryBus::class, (string) $container->getAlias(QueryBus::class));
    }

    public function testTheBusIdsAreConfigurable(): void
    {
        $container = $this->load(['command_bus' => 'write.bus', 'query_bus' => 'read.bus']);

        $this->assertBusArgument($container, MessengerCommandBus::class, 'write.bus');
        $this->assertBusArgument($container, MessengerQueryBus::class, 'read.bus');
        $this->assertHandlerTag($container, AsCommandHandler::class, 'write.bus');
        $this->assertHandlerTag($container, AsQueryHandler::class, 'read.bus');
    }

    public function testThePortsAreAliasedToTheirAdapters(): void
    {
        $container = $this->load(['query_bus' => 'read.bus']);

        self::assertSame(MessengerCommandBus::class, (string) $container->getAlias(CommandBus::class));
        self::assertSame(MessengerQueryBus::class, (string) $container->getAlias(QueryBus::class));
    }

    /**
     * An identifier the container scans becomes a resource of the pass that registers its Doctrine type.
     */
    public function testEveryIdentifierIsTaggedForItsDoctrineType(): void
    {
        $container = $this->load([]);

        self::assertTrue($container->getAutoconfiguredInstanceof()[Identifier::class]->hasTag(IdentifierTypesPass::TAG));
    }

    public function testTheValueResolverIsTaggedUnderItsClassName(): void
    {
        $container = $this->load([]);

        self::assertTrue($container->hasDefinition(IdentifierValueResolver::class));
        self::assertSame(
            [['name' => IdentifierValueResolver::class]],
            $container->getDefinition(IdentifierValueResolver::class)->getTag('controller.argument_value_resolver'),
        );
    }

    public function testTheNormalizerIsTaggedAsASerializerNormalizer(): void
    {
        $container = $this->load([]);

        self::assertTrue($container->hasDefinition(IdentifierNormalizer::class));
        self::assertSame(
            [[]],
            $container->getDefinition(IdentifierNormalizer::class)->getTag('serializer.normalizer'),
        );
    }

    public function testTheMakersAreTaggedAsMakerCommands(): void
    {
        $container = $this->load([]);

        foreach ([MakeDddContext::class, MakeDddIdentifier::class, MakeDddCommand::class, MakeDddQuery::class, MakeDddEvent::class] as $maker) {
            self::assertTrue($container->hasDefinition($maker), $maker);
            self::assertSame([[]], $container->getDefinition($maker)->getTag('maker.command'), $maker);
        }
    }

    public function testTheContextAndQueryMakersKnowWhetherAQueryBusIsNamed(): void
    {
        foreach ([MakeDddContext::class, MakeDddQuery::class] as $maker) {
            self::assertSame([false], $this->load([])->getDefinition($maker)->getArguments(), $maker);
            self::assertSame([true], $this->load(['query_bus' => 'read.bus'])->getDefinition($maker)->getArguments(), $maker);
        }
    }

    /**
     * A scalar node accepts an integer; the bundle refuses it rather than wiring the service "5".
     */
    public function testANonStringQueryBusIdIsRefused(): void
    {
        $this->expectException(InvalidConfigurationException::class);
        $this->expectExceptionMessageIsOrContains('"phil_ddd.query_bus" must be a service id.');

        $this->load(['query_bus' => 5]);
    }

    public function testANonStringCommandBusIdIsRefused(): void
    {
        $this->expectException(InvalidConfigurationException::class);
        $this->expectExceptionMessageIsOrContains('"phil_ddd.command_bus" must be a service id.');

        $this->load(['command_bus' => 5]);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function busKeys(): iterable
    {
        yield 'command bus' => ['command_bus'];
        yield 'query bus' => ['query_bus'];
    }

    #[DataProvider('busKeys')]
    public function testAnEmptyBusIdIsRefused(string $key): void
    {
        $this->expectException(InvalidConfigurationException::class);
        $this->expectExceptionMessageIsOrContains(\sprintf('phil_ddd.%s', $key));

        $this->load([$key => '']);
    }

    /**
     * `Billing` has a file named `translations`, `Shipping` no infrastructure: neither is a path.
     */
    public function testTheTranslationsFolderOfEachContextIsPrependedToTheTranslatorPaths(): void
    {
        $container = $this->prepend([]);

        self::assertSame(
            [['paths' => [self::SOURCE.'/Catalog/Infrastructure/translations', self::SOURCE.'/Ordering/Infrastructure/translations']]],
            $container->getExtensionConfig('translation'),
        );
        self::assertContains(
            (string) new GlobResource(self::SOURCE, '/*/Infrastructure/translations', false, true),
            $this->resources($container),
        );
    }

    /**
     * The application's configuration is merged after the prepended paths, and keeps the last word.
     */
    public function testThePathsComeBeforeTheConfigurationOfTheApplication(): void
    {
        $container = $this->container();
        $container->loadFromExtension('translation', ['enabled' => false]);
        $this->prependOn($container, []);

        self::assertSame(
            [
                ['paths' => [self::SOURCE.'/Catalog/Infrastructure/translations', self::SOURCE.'/Ordering/Infrastructure/translations']],
                ['enabled' => false],
            ],
            $container->getExtensionConfig('translation'),
        );
    }

    public function testTheSourceDirectoryIsConfigurable(): void
    {
        $container = $this->prepend(['context_translations' => ['source_directory' => '%kernel.project_dir%/src/Catalog/..']]);

        self::assertSame(
            [['paths' => [self::SOURCE.'/Catalog/../Catalog/Infrastructure/translations', self::SOURCE.'/Catalog/../Ordering/Infrastructure/translations']]],
            $container->getExtensionConfig('translation'),
        );
    }

    public function testTheContextTranslationsCanBeSwitchedOff(): void
    {
        self::assertSame([], $this->prepend(['context_translations' => false])->getExtensionConfig('translation'));
    }

    /**
     * The last configuration wins, as when the extension loads.
     */
    public function testTheLastConfigurationDecides(): void
    {
        $container = $this->container();
        $container->loadFromExtension('phil_ddd', ['context_translations' => false]);
        $this->prependOn($container, ['context_translations' => true]);

        self::assertCount(1, $container->getExtensionConfig('translation'));
    }

    /**
     * A source directory created later rebuilds the container in debug.
     */
    public function testAMissingSourceDirectoryAddsNoPathButIsWatched(): void
    {
        $container = $this->prepend(['context_translations' => ['source_directory' => self::SOURCE.'/Missing']]);

        self::assertSame([], $container->getExtensionConfig('translation'));
        self::assertContains((string) new FileExistenceResource(self::SOURCE.'/Missing'), $this->resources($container));
    }

    public function testASourceDirectoryWithoutTranslationsAddsNoPath(): void
    {
        $container = $this->prepend(['context_translations' => ['source_directory' => self::SOURCE.'/Shipping']]);

        self::assertSame([], $container->getExtensionConfig('translation'));
    }

    public function testASourceDirectoryThatIsNotAStringAddsNoPath(): void
    {
        $container = $this->container();
        $container->setParameter('contexts', ['src']);
        $this->prependOn($container, ['context_translations' => ['source_directory' => '%contexts%']]);

        self::assertSame([], $container->getExtensionConfig('translation'));
        self::assertSame([], $this->resources($container));
    }

    /**
     * Without `symfony/translation`'s bundle, there is no `translation` extension to configure.
     */
    public function testNothingIsPrependedWithoutTheTranslationExtension(): void
    {
        $container = $this->container([]);
        $this->prependOn($container, []);

        self::assertSame([], $container->getExtensionConfig('translation'));
        self::assertSame([], $this->resources($container));
    }

    /**
     * `Billing` has files named `assets` and `templates`: neither is a path.
     */
    public function testTheTemplatesFolderOfEachContextIsATwigPathNamedAfterTheContext(): void
    {
        $container = $this->prepend([], ['twig']);

        self::assertSame(
            [['paths' => [self::SOURCE.'/Catalog/Infrastructure/templates' => 'Catalog', self::SOURCE.'/Ordering/Infrastructure/templates' => 'Ordering']]],
            $container->getExtensionConfig('twig'),
        );
        self::assertSame(
            [(string) new GlobResource(self::SOURCE, '/*/Infrastructure/templates', false, true)],
            $this->resources($container),
        );
    }

    public function testTheAssetsFolderOfEachContextIsAnAssetPathNamedAfterTheContextInSnakeCase(): void
    {
        $container = $this->prepend([], ['asset_mapper']);

        self::assertSame(
            [['paths' => [self::SOURCE.'/Catalog/Infrastructure/assets' => 'catalog', self::SOURCE.'/Ordering/Infrastructure/assets' => 'ordering']]],
            $container->getExtensionConfig('asset_mapper'),
        );
        self::assertSame(
            [(string) new GlobResource(self::SOURCE, '/*/Infrastructure/assets', false, true)],
            $this->resources($container),
        );
    }

    /**
     * `Catalog` has assets and no controller. The project has no `assets/controllers/`, which StimulusBundle would
     * refuse as a path; the two folders are watched all the same.
     */
    public function testTheControllersFolderOfEachContextIsAControllerPath(): void
    {
        $container = $this->prepend([], ['asset_mapper', 'stimulus']);

        self::assertSame(
            [['controller_paths' => [self::SOURCE.'/Ordering/Infrastructure/assets/controllers']]],
            $container->getExtensionConfig('stimulus'),
        );
        self::assertContains((string) new FileExistenceResource(self::SOURCE.'/Catalog/Infrastructure/assets/controllers'), $this->resources($container));
        self::assertContains((string) new FileExistenceResource(self::SOURCE.'/Ordering/Infrastructure/assets/controllers'), $this->resources($container));
        self::assertContains((string) new FileExistenceResource(self::PROJECT.'/assets/controllers'), $this->resources($container));
    }

    /**
     * A configured path replaces the default one of StimulusBundle, which the application still counts on.
     */
    public function testTheDefaultControllerPathIsKeptWhenTheApplicationConfiguresNone(): void
    {
        $container = $this->container(['asset_mapper', 'stimulus']);
        $container->setParameter('kernel.project_dir', self::DISPLAY);
        $container->loadFromExtension('stimulus', ['controllers_json' => 'controllers.json']);
        $this->prependOn($container, []);

        self::assertSame(
            [
                ['controller_paths' => [
                    self::DISPLAY.'/src/Billing/Infrastructure/assets/controllers',
                    self::DISPLAY.'/src/Ordering/Infrastructure/assets/controllers',
                    self::DISPLAY.'/assets/controllers',
                ]],
                ['controllers_json' => 'controllers.json'],
            ],
            $container->getExtensionConfig('stimulus'),
        );
    }

    public function testTheControllerPathsOfTheApplicationReplaceTheDefaultOne(): void
    {
        $container = $this->container(['asset_mapper', 'stimulus']);
        $container->setParameter('kernel.project_dir', self::DISPLAY);
        $container->loadFromExtension('stimulus', ['controllers_json' => 'controllers.json']);
        $container->loadFromExtension('stimulus', ['controller_paths' => ['front']]);
        $this->prependOn($container, ['context_assets' => ['source_directory' => self::SOURCE]]);

        self::assertSame(
            ['controller_paths' => [self::SOURCE.'/Ordering/Infrastructure/assets/controllers']],
            $container->getExtensionConfig('stimulus')[0],
        );
    }

    /**
     * Without a controller in a context, StimulusBundle keeps its own default.
     */
    public function testWithoutAControllerInAContextStimulusIsLeftAlone(): void
    {
        $container = $this->container(['asset_mapper', 'stimulus']);
        $container->setParameter('kernel.project_dir', self::DISPLAY);
        $this->prependOn($container, ['context_assets' => ['source_directory' => self::SOURCE.'/Shipping']]);

        self::assertSame([], $container->getExtensionConfig('asset_mapper'));
        self::assertSame([], $container->getExtensionConfig('stimulus'));
    }

    /**
     * StimulusBundle finds the file of a controller through AssetMapper: without it, there is nothing to add.
     */
    public function testWithoutAssetMapperStimulusIsLeftAlone(): void
    {
        self::assertSame([], $this->prepend([], ['stimulus'])->getExtensionConfig('stimulus'));
    }

    /**
     * `Catalog` has a domain, `Ordering` none.
     */
    public function testTheDomainOfEachContextIsMappedUnderTheNameOfTheContext(): void
    {
        $container = $this->container(['doctrine']);
        $container->loadFromExtension('doctrine', ['orm' => ['mappings' => ['Legacy' => ['prefix' => 'App\Legacy']]]]);
        $this->prependOn($container, []);

        self::assertSame(
            ['orm' => ['entity_managers' => ['default' => ['mappings' => [
                'Catalog' => ['type' => 'attribute', 'is_bundle' => false, 'dir' => self::SOURCE.'/Catalog/Domain', 'prefix' => 'App\Catalog\Domain'],
            ]]]]],
            $container->getExtensionConfig('doctrine')[0],
        );
        self::assertCount(2, $container->getExtensionConfig('doctrine'));
        self::assertSame(
            [(string) new GlobResource(self::SOURCE, '/*/Domain', false, true)],
            $this->resources($container),
        );
    }

    public function testTheNamespaceOfTheSourceDirectoryIsConfigurable(): void
    {
        $container = $this->container(['doctrine']);
        $container->loadFromExtension('doctrine', ['orm' => []]);
        $this->prependOn($container, ['context_mappings' => ['namespace' => '\Acme\Hub\\']]);

        self::assertStringContainsString('"prefix":"Acme\\\\Hub\\\\Catalog\\\\Domain"', json_encode($container->getExtensionConfig('doctrine')[0], \JSON_THROW_ON_ERROR));
    }

    /**
     * The domains are watched, and nothing switches the ORM on.
     */
    public function testWithoutAnOrmNothingIsMapped(): void
    {
        $container = $this->container(['doctrine']);
        $container->loadFromExtension('doctrine', ['dbal' => ['url' => 'sqlite:///:memory:']]);
        $this->prependOn($container, []);

        self::assertCount(1, $container->getExtensionConfig('doctrine'));
        self::assertCount(1, $this->resources($container));
    }

    public function testTheMappingsCanBeSwitchedOff(): void
    {
        $container = $this->container(['doctrine']);
        $container->loadFromExtension('doctrine', ['orm' => []]);
        $this->prependOn($container, ['context_mappings' => false]);

        self::assertCount(1, $container->getExtensionConfig('doctrine'));
        self::assertSame([], $this->resources($container));
    }

    /**
     * `Billing` has a file named `translations`, but no template, script, catalog or entity: nothing is out of place.
     */
    public function testThePlacementIsCheckedOnlyWhenAsked(): void
    {
        $misplaced = ['source_directory' => self::PROJECT];

        $this->load(['context_placement' => ['enabled' => true, 'source_directory' => self::SOURCE]]);
        $this->load(['context_placement' => ['enabled' => false] + $misplaced]);

        $this->expectException(LogicException::class);
        $this->load(['context_placement' => $misplaced]);
    }

    public function testAPlacementSourceDirectoryThatIsNotAPathIsRefused(): void
    {
        $this->expectException(InvalidConfigurationException::class);
        $this->expectExceptionMessageIsOrContains('"phil_ddd.context_placement.source_directory" must be a path.');

        $this->load(['context_placement' => ['source_directory' => 5]]);
    }

    /**
     * @return iterable<string, array{string, list<string>, list<string>}>
     */
    public static function switches(): iterable
    {
        yield 'translations' => ['context_translations', ['translation'], ['asset_mapper', 'stimulus', 'twig']];
        yield 'assets' => ['context_assets', ['asset_mapper', 'stimulus'], ['translation', 'twig']];
        yield 'templates' => ['context_templates', ['twig'], ['asset_mapper', 'stimulus', 'translation']];
    }

    /**
     * @param list<string> $off
     * @param list<string> $on
     */
    #[DataProvider('switches')]
    public function testEachKindOfFolderHasItsOwnSwitchAndItsOwnSourceDirectory(string $option, array $off, array $on): void
    {
        foreach ([false, ['source_directory' => self::SOURCE.'/Shipping']] as $value) {
            $container = $this->prepend([$option => $value], [...$off, ...$on]);

            foreach ($off as $extension) {
                self::assertSame([], $container->getExtensionConfig($extension), $extension);
            }
            foreach ($on as $extension) {
                self::assertCount(1, $container->getExtensionConfig($extension), $extension);
            }
        }
    }

    /**
     * @param array<string, mixed> $config
     * @param list<string>         $extensions
     */
    private function prepend(array $config, array $extensions = ['translation']): ContainerBuilder
    {
        $container = $this->container($extensions);
        $this->prependOn($container, $config);

        return $container;
    }

    /**
     * A container with the bundle's extension and those of the packages an application installs, by alias.
     *
     * @param list<string> $extensions
     */
    private function container(array $extensions = ['translation']): ContainerBuilder
    {
        $extension = new PhilDddBundle()->getContainerExtension();
        self::assertNotNull($extension);

        $container = new ContainerBuilder();
        $container->setParameter('kernel.project_dir', self::PROJECT);
        $container->registerExtension($extension);

        foreach ($extensions as $alias) {
            $container->registerExtension(new class($alias) extends Extension {
                public function __construct(private readonly string $alias)
                {
                }

                public function load(array $configs, ContainerBuilder $container): void
                {
                }

                #[Override]
                public function getAlias(): string
                {
                    return $this->alias;
                }
            });
        }

        return $container;
    }

    /**
     * @param array<string, mixed> $config
     */
    private function prependOn(ContainerBuilder $container, array $config): void
    {
        $extension = $container->getExtension('phil_ddd');
        self::assertInstanceOf(PrependExtensionInterface::class, $extension);

        $container->loadFromExtension('phil_ddd', $config);
        $extension->prepend($container);
    }

    /**
     * The resources that watch the contexts.
     *
     * @return list<string>
     */
    private function resources(ContainerBuilder $container): array
    {
        $watching = array_filter(
            $container->getResources(),
            static fn (ResourceInterface $resource): bool => $resource instanceof GlobResource || $resource instanceof FileExistenceResource,
        );

        return array_values(array_map(static fn (ResourceInterface $resource): string => (string) $resource, $watching));
    }

    /**
     * @param array<string, mixed> $config
     */
    private function load(array $config): ContainerBuilder
    {
        $container = new ContainerBuilder();
        $container->setParameter('kernel.project_dir', self::PROJECT);

        $bundle = new PhilDddBundle();
        $extension = $bundle->getContainerExtension();
        self::assertNotNull($extension);
        self::assertSame('phil_ddd', $extension->getAlias());

        $extension->load([$config], $container);

        return $container;
    }

    private function assertBusArgument(ContainerBuilder $container, string $service, string $bus): void
    {
        $argument = $container->getDefinition($service)->getArgument(0);

        self::assertInstanceOf(Reference::class, $argument);
        self::assertSame($bus, (string) $argument);
    }

    /**
     * @param class-string<AsCommandHandler|AsQueryHandler> $attribute
     */
    private function assertHandlerTag(ContainerBuilder $container, string $attribute, string $bus): void
    {
        $configurators = $container->getAttributeAutoconfigurators();

        self::assertArrayHasKey($attribute, $configurators);
        self::assertCount(1, $configurators[$attribute]);

        $definition = new ChildDefinition('');
        $configurators[$attribute][0]($definition, new $attribute(), new ReflectionClass(stdClass::class));

        self::assertSame([['bus' => $bus]], $definition->getTag('messenger.message_handler'));
    }
}
