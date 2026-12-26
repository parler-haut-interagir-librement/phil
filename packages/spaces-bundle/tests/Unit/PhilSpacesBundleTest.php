<?php

declare(strict_types=1);

namespace Phil\SpacesBundle\Tests\Unit;

use LogicException;
use Phil\Spaces\Contract\SpaceStoreInterface;
use Phil\Spaces\Event\ModuleEnabled;
use Phil\Spaces\Exception\InvalidModule;
use Phil\Spaces\Exception\InvalidModuleRegistry;
use Phil\Spaces\InMemorySpaceStore;
use Phil\Spaces\ModuleDefinition;
use Phil\Spaces\ModuleRegistry;
use Phil\Spaces\SpaceRef;
use Phil\Spaces\Spaces;
use Phil\SpacesBundle\Application\SpaceAccess;
use Phil\SpacesBundle\Application\SpaceAdministration;
use Phil\SpacesBundle\Application\SpaceKinds;
use Phil\SpacesBundle\Infrastructure\DependencyInjection\ModuleRegistryFactory;
use Phil\SpacesBundle\Infrastructure\Doctrine\DoctrineSpaceStore;
use Phil\SpacesBundle\Infrastructure\Http\ModuleLabels;
use Phil\SpacesBundle\Infrastructure\Http\ModuleList;
use Phil\SpacesBundle\Infrastructure\Http\SettingsForm;
use Phil\SpacesBundle\Infrastructure\Http\SpaceGuard;
use Phil\SpacesBundle\Infrastructure\Http\SpaceModulesController;
use Phil\SpacesBundle\Infrastructure\RequestSpaceStore;
use Phil\SpacesBundle\Infrastructure\Security\SpaceVoter;
use Phil\SpacesBundle\Infrastructure\Twig\SpacesExtension;
use Phil\SpacesBundle\PhilSpacesBundle;
use Phil\SpacesBundle\Tests\Unit\Fixture\Clubs;
use Phil\SpacesBundle\Tests\Unit\Fixture\WatchedStore;
use Phil\SpacesBundle\Tests\Unit\Fixture\World;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;
use Symfony\Component\Config\Definition\Exception\InvalidConfigurationException;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Definition;
use Symfony\Component\DependencyInjection\Extension\ExtensionInterface;
use Symfony\Component\DependencyInjection\Extension\PrependExtensionInterface;
use Symfony\Component\DependencyInjection\ParameterBag\ParameterBag;
use Symfony\Component\DependencyInjection\Reference;
use Symfony\Component\EventDispatcher\EventDispatcher;
use Symfony\Component\Security\Core\Authentication\Token\UsernamePasswordToken;
use Symfony\Component\Security\Core\Authorization\AccessDecisionManager;
use Throwable;

#[CoversClass(PhilSpacesBundle::class)]
#[CoversClass(ModuleRegistryFactory::class)]
final class PhilSpacesBundleTest extends TestCase
{
    private const array EVERYTHING = ['TwigBundle', 'SecurityBundle', 'PhilUxKitBundle'];

    public function testTheServicesInMemory(): void
    {
        $container = $this->container([['store' => 'memory', 'modules' => [['name' => 'forum', 'label' => 'Forum']]]]);
        $container->register('event_dispatcher', EventDispatcher::class)->setPublic(true);
        $container->register(Clubs::class)->setAutoconfigured(true);
        $container->register('app.wiki', ModuleDefinition::class)->setArguments(['wiki', 'Wiki'])->setAutoconfigured(true);
        // Tagged by hand and autoconfigured: once in the registry all the same.
        $container->register('app.gallery', ModuleDefinition::class)->setArguments(['gallery', 'Gallery'])->setAutoconfigured(true)->addTag('phil_spaces.module');
        $container->getDefinition(SpaceKinds::class)->setPublic(true);
        $container->getDefinition('phil_spaces.store')->setPublic(true);
        $container->compile(true);

        $spaces = $this->service($container, Spaces::class);
        self::assertSame(['forum', 'wiki', 'gallery'], array_keys($this->service($container, ModuleRegistry::class)->all()));
        self::assertInstanceOf(InMemorySpaceStore::class, $container->get('phil_spaces.store'));
        self::assertInstanceOf(RequestSpaceStore::class, $container->get(SpaceStoreInterface::class));
        self::assertInstanceOf(Clubs::class, $this->service($container, SpaceKinds::class)->find('group'));

        $chess = new SpaceRef('group', 'chess');
        $heard = [];
        $this->service($container, EventDispatcher::class, 'event_dispatcher')->addListener(ModuleEnabled::class, static function (object $event) use (&$heard): void {
            $heard[] = $event;
        });
        $this->service($container, SpaceAdministration::class)->enable($chess, 'forum', 0);
        self::assertCount(1, $heard);
        self::assertTrue($spaces->view($chess)->isActive('forum'));
        self::assertTrue($this->service($container, SpaceAccess::class)->manages(World::user('ada'), $chess));
    }

    public function testTheTagsAndTheResetOfTheMemory(): void
    {
        $container = $this->container([[]], self::EVERYTHING);

        self::assertSame([['method' => 'reset']], $container->getDefinition(RequestSpaceStore::class)->getTag('kernel.reset'));
        self::assertTrue($container->getDefinition(SpaceVoter::class)->hasTag('security.voter'));
        self::assertTrue($container->getDefinition(SpacesExtension::class)->hasTag('twig.attribute_extension'));
        self::assertTrue($container->getDefinition(SpacesExtension::class)->hasTag('twig.runtime'));
        self::assertTrue($container->getDefinition(SpaceModulesController::class)->hasTag('controller.service_arguments'));
        self::assertTrue($container->getDefinition(SpaceModulesController::class)->isPublic());
    }

    /**
     * Asking `ROLE_USER` builds every voter: a wrong registry breaks the pages of the spaces, not the whole site.
     */
    public function testAWrongRegistryStopsOnlyWhatAsksForASpace(): void
    {
        $container = $this->container([['store' => 'memory', 'modules' => [['name' => 'forum', 'label' => 'Forum', 'requires' => ['absent']]]]]);
        $container->register(Clubs::class)->setAutoconfigured(true);
        $container->getDefinition(SpaceVoter::class)->setPublic(true);
        $container->compile(true);
        $decisions = new AccessDecisionManager([$this->service($container, SpaceVoter::class)]);
        $token = new UsernamePasswordToken(World::user('ada'), 'main');

        self::assertFalse($decisions->decide($token, ['ROLE_USER']));
        $this->expectException(InvalidModuleRegistry::class);
        $decisions->decide($token, ['forum.post'], new SpaceRef('group', 'chess'));
    }

    public function testTheStoreOfTheApplicationIsReadOncePerRequest(): void
    {
        $container = $this->container([['store' => 'memory']]);
        $container->register('phil_spaces.store', WatchedStore::class)->setPublic(true);
        // What Symfony does when a single class of the application implements the interface.
        $container->setAlias(SpaceStoreInterface::class, 'phil_spaces.store')->setPublic(true);
        $container->compile(true);
        $spaces = $this->service($container, Spaces::class);
        $spaces->view(new SpaceRef('group', 'chess'));
        $spaces->view(new SpaceRef('group', 'chess'));

        self::assertSame(1, $this->service($container, WatchedStore::class, 'phil_spaces.store')->reads);
    }

    public function testTheStoreInDoctrine(): void
    {
        $store = $this->container([['entity_manager' => 'spaces']])->getDefinition('phil_spaces.store');

        self::assertSame(DoctrineSpaceStore::class, $store->getClass());
        self::assertEquals([new Reference('doctrine.orm.spaces_entity_manager')], $store->getArguments());
        self::assertEquals([new Reference('doctrine.orm.default_entity_manager')], $this->container([[]])->getDefinition('phil_spaces.store')->getArguments());
    }

    /**
     * @param list<string>         $bundles
     * @param array<string, mixed> $config
     */
    #[DataProvider('applications')]
    public function testWhatTheApplicationHas(array $bundles, array $config, bool $twig, bool $pages): void
    {
        $container = $this->container([$config], $bundles);

        self::assertSame([$twig, $pages, $pages], [$container->hasDefinition(SpacesExtension::class), $container->hasDefinition(SpaceModulesController::class), $container->hasDefinition(SpaceGuard::class)]);
    }

    /**
     * @return iterable<string, array{list<string>, array<string, mixed>, bool, bool}>
     */
    public static function applications(): iterable
    {
        yield 'nothing' => [[], [], false, false];
        yield 'without Twig' => [['SecurityBundle', 'PhilUxKitBundle'], [], false, false];
        yield 'without Security' => [['TwigBundle', 'PhilUxKitBundle'], [], true, false];
        yield 'without the kit' => [['TwigBundle', 'SecurityBundle'], [], true, false];
        yield 'on its own layout' => [['TwigBundle', 'SecurityBundle'], ['pages' => ['layout' => 'base.html.twig']], true, true];
        yield 'on its own layout, without Security' => [['TwigBundle'], ['pages' => ['layout' => 'base.html.twig']], true, false];
        yield 'everything' => [self::EVERYTHING, [], true, true];
        yield 'pages off' => [self::EVERYTHING, ['pages' => false], true, false];
    }

    /**
     * The functional suite builds the services; this says it of each, kernel or not.
     */
    public function testEachServiceIsGivenWhatItsClassAsks(): void
    {
        $container = $this->container([[]], self::EVERYTHING);

        foreach ([SpacesExtension::class, ModuleLabels::class, ModuleList::class, SettingsForm::class, SpaceGuard::class, SpaceModulesController::class] as $class) {
            self::assertCount(new ReflectionMethod($class, '__construct')->getNumberOfParameters(), $container->getDefinition($class)->getArguments(), $class);
        }
    }

    public function testTheLayoutAndTheDomainOfThePages(): void
    {
        $container = $this->container([[]], self::EVERYTHING);
        self::assertSame('@PhilSpaces/layout.html.twig', $container->getDefinition(SpaceGuard::class)->getArgument(6));
        self::assertSame('messages', $container->getDefinition(ModuleLabels::class)->getArgument(1));

        $container = $this->container([['pages' => ['layout' => 'base.html.twig', 'translation_domain' => 'modules']]], self::EVERYTHING);
        self::assertSame('base.html.twig', $container->getDefinition(SpaceGuard::class)->getArgument(6));
        self::assertSame('modules', $container->getDefinition(ModuleLabels::class)->getArgument(1));
    }

    /**
     * @param array<string, mixed>    $config
     * @param class-string<Throwable> $exception
     */
    #[DataProvider('wrongConfigurations')]
    public function testAWrongConfigurationStopsTheBuild(array $config, string $exception, string $message): void
    {
        $this->expectException($exception);
        $this->expectExceptionMessageMatches($message);
        $this->container([$config]);
    }

    /**
     * @return iterable<string, array{array<string, mixed>, class-string<Throwable>, string}>
     */
    public static function wrongConfigurations(): iterable
    {
        yield 'a module that is not a map' => [['modules' => ['forum']], InvalidConfigurationException::class, '/A module is a map of name, label, kinds, requires, permissions, settings and tab; "forum" is not\./'];
        yield 'a wrong definition' => [['modules' => [['name' => 'Not a name', 'label' => 'x']]], InvalidModule::class, '/./'];
        yield 'another store' => [['store' => 'redis'], InvalidConfigurationException::class, '/"doctrine", "memory"/'];
        yield 'no entity manager' => [['entity_manager' => ''], InvalidConfigurationException::class, '/entity_manager/'];
        yield 'no layout' => [['pages' => ['layout' => '']], InvalidConfigurationException::class, '/layout/'];
        yield 'no domain' => [['pages' => ['translation_domain' => '']], InvalidConfigurationException::class, '/translation_domain/'];
    }

    public function testTheModulesOfTwoFiles(): void
    {
        $container = $this->container([['store' => 'memory', 'modules' => ['a' => ['name' => 'forum', 'label' => 'Forum']]], ['modules' => [['name' => 'wiki', 'label' => 'Wiki']]]]);
        $container->compile(true);

        self::assertSame(['forum', 'wiki'], array_keys($this->service($container, ModuleRegistry::class)->all()));
    }

    /**
     * @param list<array<string, mixed>> $configs
     * @param array<string, mixed>       $expected
     */
    #[DataProvider('mappings')]
    public function testTheMappingGoesToTheEntityManager(array $configs, array $expected): void
    {
        $container = $this->builder([]);
        $doctrine = self::createStub(ExtensionInterface::class);
        $doctrine->method('getAlias')->willReturn('doctrine');
        $container->registerExtension($doctrine);

        $extension = new PhilSpacesBundle()->getContainerExtension();
        self::assertInstanceOf(PrependExtensionInterface::class, $extension);
        $container->registerExtension($extension);

        foreach ($configs as $config) {
            $container->loadFromExtension('phil_spaces', $config);
        }

        $extension->prepend($container);

        self::assertSame([['orm' => $expected]], $container->getExtensionConfig('doctrine'));
    }

    /**
     * @return iterable<string, array{list<array<string, mixed>>, array<string, mixed>}>
     */
    public static function mappings(): iterable
    {
        $mappings = ['mappings' => ['PhilSpacesBundle' => ['type' => 'attribute', 'is_bundle' => false, 'dir' => \dirname(__DIR__, 2).'/src/Domain/Model', 'prefix' => 'Phil\SpacesBundle\Domain\Model']]];

        yield 'by default' => [[[]], $mappings];
        yield 'named' => [[['entity_manager' => 'spaces']], ['entity_managers' => ['spaces' => $mappings]]];
        yield 'the last file wins' => [[['entity_manager' => 'first'], ['store' => 'doctrine'], ['entity_manager' => 'last'], ['entity_manager' => '']], ['entity_managers' => ['last' => $mappings]]];
    }

    public function testTheRegistryTakesServicesOfTheSameKey(): void
    {
        $services = static function (): iterable {
            yield 'module' => new ModuleDefinition('wiki', 'Wiki');
            yield 'module' => new ModuleDefinition('gallery', 'Gallery');
        };

        self::assertSame(['forum', 'wiki', 'gallery'], array_keys(ModuleRegistryFactory::create([['name' => 'forum', 'label' => 'Forum']], $services())->all()));
    }

    public function testNoMappingWithoutDoctrine(): void
    {
        $container = $this->builder([]);
        $extension = new PhilSpacesBundle()->getContainerExtension();
        self::assertInstanceOf(PrependExtensionInterface::class, $extension);
        $extension->prepend($container);

        self::assertSame([], $container->getExtensionConfig('doctrine'));
    }

    /**
     * @param list<array<string, mixed>> $configs
     * @param list<string>               $bundles
     */
    private function container(array $configs, array $bundles = []): ContainerBuilder
    {
        $container = $this->builder($bundles);
        $bundle = new PhilSpacesBundle();
        $bundle->build($container);
        ($bundle->getContainerExtension() ?? throw new LogicException('No extension.'))->load($configs, $container);

        return $container;
    }

    /**
     * @param list<string> $bundles
     */
    private function builder(array $bundles): ContainerBuilder
    {
        return new ContainerBuilder(new ParameterBag([
            'kernel.bundles' => array_fill_keys($bundles, Definition::class),
            'kernel.environment' => 'test',
            'kernel.build_dir' => sys_get_temp_dir(),
            'kernel.debug' => true,
        ]));
    }

    /**
     * @template T of object
     *
     * @param class-string<T> $class
     *
     * @return T
     */
    private function service(ContainerBuilder $container, string $class, ?string $id = null): object
    {
        $service = $container->get($id ?? $class);
        self::assertInstanceOf($class, $service);

        return $service;
    }
}
