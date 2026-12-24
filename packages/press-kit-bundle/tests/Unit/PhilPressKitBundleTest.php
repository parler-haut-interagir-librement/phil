<?php

declare(strict_types=1);

namespace Phil\PressKitBundle\Tests\Unit;

use Phil\PressKitBundle\Application\Contract\KitFiles;
use Phil\PressKitBundle\Application\PressKitArchive;
use Phil\PressKitBundle\Application\PressKits;
use Phil\PressKitBundle\Application\PressKitText;
use Phil\PressKitBundle\Domain\Contract\PressKitStore;
use Phil\PressKitBundle\Infrastructure\Doctrine\DbalPressKitStore;
use Phil\PressKitBundle\Infrastructure\Doctrine\PressKitSchemaListener;
use Phil\PressKitBundle\Infrastructure\Http\PressKitController;
use Phil\PressKitBundle\Infrastructure\Media\MediaLibraryKitFiles;
use Phil\PressKitBundle\Infrastructure\Memory\InMemoryPressKitStore;
use Phil\PressKitBundle\PhilPressKitBundle;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Config\Definition\Exception\InvalidConfigurationException;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Extension\ExtensionInterface;
use Symfony\Component\DependencyInjection\Reference;

#[CoversClass(PhilPressKitBundle::class)]
final class PhilPressKitBundleTest extends TestCase
{
    public function testTheAlias(): void
    {
        self::assertSame('phil_press_kit', $this->extension()->getAlias());
    }

    public function testTheDoctrineStoreIsTheDefault(): void
    {
        $container = $this->load([]);

        self::assertTrue($container->getParameter('phil_press_kit.enabled'));
        self::assertSame(DbalPressKitStore::class, (string) $container->getAlias(PressKitStore::class));
        self::assertTrue($container->getAlias(PressKitStore::class)->isPublic());
        $store = $container->getDefinition(DbalPressKitStore::class);
        self::assertEquals([new Reference('doctrine.dbal.default_connection'), 'phil_press_kit_'], $store->getArguments());

        $listener = $container->getDefinition(PressKitSchemaListener::class);
        self::assertEquals([new Reference('doctrine.dbal.default_connection'), 'phil_press_kit_'], $listener->getArguments());
        self::assertSame([['event' => 'postGenerateSchema', 'connection' => 'default']], $listener->getTag('doctrine.event_listener'));
        self::assertFalse($container->hasDefinition(InMemoryPressKitStore::class));
    }

    public function testTheDoctrineStoreMayBeNamed(): void
    {
        self::assertSame(DbalPressKitStore::class, (string) $this->load([['store' => 'doctrine']])->getAlias(PressKitStore::class));
    }

    public function testTheConnectionAndThePrefixMayBeChosen(): void
    {
        $container = $this->load([['connection' => 'press', 'table_prefix' => 'app_press_']]);

        self::assertEquals([new Reference('doctrine.dbal.press_connection'), 'app_press_'], $container->getDefinition(DbalPressKitStore::class)->getArguments());
        self::assertSame([['event' => 'postGenerateSchema', 'connection' => 'press']], $container->getDefinition(PressKitSchemaListener::class)->getTag('doctrine.event_listener'));
    }

    public function testTheMemoryStoreForTests(): void
    {
        $container = $this->load([['store' => 'memory']]);

        self::assertSame(InMemoryPressKitStore::class, (string) $container->getAlias(PressKitStore::class));
        self::assertTrue($container->getAlias(PressKitStore::class)->isPublic());
        self::assertTrue($container->hasDefinition(InMemoryPressKitStore::class));
        self::assertFalse($container->hasDefinition(DbalPressKitStore::class));
        self::assertFalse($container->hasDefinition(PressKitSchemaListener::class));
    }

    public function testTheServices(): void
    {
        $container = $this->load([['template' => 'press/kit.html.twig', 'archive' => ['max_bytes' => 1000, 'headings' => ['facts' => 'Fiche']]]]);

        $kits = $container->getDefinition(PressKits::class);
        self::assertTrue($kits->isPublic());
        self::assertEquals([new Reference(PressKitStore::class), new Reference('phil_press_kit.clock'), new Reference(KitFiles::class)], $kits->getArguments());
        self::assertTrue($container->hasDefinition('phil_press_kit.clock'));

        self::assertSame(MediaLibraryKitFiles::class, (string) $container->getAlias(KitFiles::class));
        self::assertCount(2, $container->getDefinition(MediaLibraryKitFiles::class)->getArguments());
        self::assertSame([['facts' => 'Fiche']], $container->getDefinition(PressKitText::class)->getArguments());

        $archive = $container->getDefinition(PressKitArchive::class);
        self::assertTrue($archive->isPublic());
        self::assertEquals([new Reference(KitFiles::class), new Reference(PressKitText::class), 1000], $archive->getArguments());

        $controller = $container->getDefinition(PressKitController::class);
        self::assertTrue($controller->isPublic());
        self::assertTrue($controller->hasTag('controller.service_arguments'));
        self::assertEquals([new Reference(PressKits::class), new Reference(PressKitArchive::class), new Reference(KitFiles::class), new Reference('twig'), 'press/kit.html.twig'], $controller->getArguments());
    }

    public function testTheDefaults(): void
    {
        $container = $this->load([]);

        self::assertSame([[]], $container->getDefinition(PressKitText::class)->getArguments());
        self::assertSame(PressKitArchive::DEFAULT_MAX_BYTES, $container->getDefinition(PressKitArchive::class)->getArgument(2));
        self::assertSame('@PhilPressKit/page.html.twig', $container->getDefinition(PressKitController::class)->getArgument(4));
    }

    public function testTheBundleCanBeDisabled(): void
    {
        $container = $this->load([['enabled' => false]]);

        self::assertFalse($container->getParameter('phil_press_kit.enabled'));
        self::assertFalse($container->has(PressKitStore::class));
        self::assertFalse($container->hasDefinition(PressKits::class));
    }

    /**
     * @return iterable<string, array{array<string, mixed>, string}>
     */
    public static function badConfigurations(): iterable
    {
        yield 'store' => [['store' => 'redis'], 'The value "redis" is not allowed for path "phil_press_kit.store"'];
        yield 'prefix' => [['table_prefix' => 'Bad'], 'A table prefix is a lowercase letter then up to 39 lowercase letters'];
        yield 'prefix not text' => [['table_prefix' => 1], 'A table prefix is a lowercase letter then up to 39 lowercase letters'];
        yield 'connection' => [['connection' => ''], 'The path "phil_press_kit.connection" cannot contain an empty value'];
        yield 'template' => [['template' => ''], 'The path "phil_press_kit.template" cannot contain an empty value'];
        yield 'max bytes' => [['archive' => ['max_bytes' => 0]], 'Should be greater than or equal to 1'];
        yield 'heading section' => [['archive' => ['headings' => ['facts' => 'Fiche', 'trailer' => 'Bande-annonce']]], 'The sections of the headings are facts, description, history, features, logos, team, quotes, awards, links, contact, credits; {"facts":"Fiche","trailer":"Bande-annonce"} names another.'];
        yield 'empty heading' => [['archive' => ['headings' => ['facts' => '']]], 'cannot contain an empty value'];
    }

    /**
     * @param array<string, mixed> $config
     */
    #[DataProvider('badConfigurations')]
    public function testABadConfigurationStopsTheContainer(array $config, string $message): void
    {
        $this->expectException(InvalidConfigurationException::class);
        $this->expectExceptionMessageIsOrContains($message);

        $this->load([$config]);
    }

    /**
     * @param list<array<string, mixed>> $configs
     */
    private function load(array $configs): ContainerBuilder
    {
        $container = new ContainerBuilder();
        $this->extension()->load($configs, $container);

        return $container;
    }

    private function extension(): ExtensionInterface
    {
        $extension = new PhilPressKitBundle()->getContainerExtension();
        self::assertInstanceOf(ExtensionInterface::class, $extension);

        return $extension;
    }
}
