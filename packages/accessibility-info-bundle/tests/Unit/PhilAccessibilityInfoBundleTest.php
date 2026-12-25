<?php

declare(strict_types=1);

namespace Phil\AccessibilityInfoBundle\Tests\Unit;

use Phil\AccessibilityInfoBundle\Application\AccessNeedsVault;
use Phil\AccessibilityInfoBundle\Application\Contract\AccessNeedsSealer;
use Phil\AccessibilityInfoBundle\Domain\Contract\AccessNeedsStore;
use Phil\AccessibilityInfoBundle\Domain\Contract\InfoStore;
use Phil\AccessibilityInfoBundle\Infrastructure\DependencyInjection\AccessibilityInfoServices;
use Phil\AccessibilityInfoBundle\Infrastructure\Doctrine\AccessibilityInfoSchemaListener;
use Phil\AccessibilityInfoBundle\Infrastructure\Doctrine\DbalAccessNeedsStore;
use Phil\AccessibilityInfoBundle\Infrastructure\Doctrine\DbalInfoStore;
use Phil\AccessibilityInfoBundle\Infrastructure\Http\OrganizerController;
use Phil\AccessibilityInfoBundle\Infrastructure\Http\PageController;
use Phil\AccessibilityInfoBundle\Infrastructure\KeyManagement\KeyManagementSealer;
use Phil\AccessibilityInfoBundle\Infrastructure\Memory\InMemoryAccessNeedsStore;
use Phil\AccessibilityInfoBundle\Infrastructure\Memory\InMemoryInfoStore;
use Phil\AccessibilityInfoBundle\Infrastructure\Privacy\AccessNeedsPrivacy;
use Phil\AccessibilityInfoBundle\PhilAccessibilityInfoBundle;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Config\Definition\Exception\InvalidConfigurationException;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\DependencyInjection\Extension\ExtensionInterface;
use Symfony\Component\DependencyInjection\Reference;
use Symfony\Component\Yaml\Yaml;

#[CoversClass(PhilAccessibilityInfoBundle::class)]
#[CoversClass(AccessibilityInfoServices::class)]
final class PhilAccessibilityInfoBundleTest extends TestCase
{
    public function testByDefaultTheInformationIsKeptInTheTablesOfTheDefaultConnection(): void
    {
        $container = $this->load([]);

        self::assertSame(DbalInfoStore::class, (string) $container->getAlias(InfoStore::class));
        self::assertTrue($container->getAlias(InfoStore::class)->isPublic());
        self::assertEquals([new Reference('doctrine.dbal.default_connection')], $container->getDefinition(DbalInfoStore::class)->getArguments());
        self::assertSame(
            [['event' => 'postGenerateSchema', 'connection' => 'default']],
            $container->getDefinition(AccessibilityInfoSchemaListener::class)->getTag('doctrine.event_listener'),
        );
        self::assertFalse($container->has(AccessNeedsVault::class));

        $page = $container->getDefinition(PageController::class);
        self::assertTrue($page->isPublic());
        self::assertTrue($page->hasTag('controller.service_arguments'));
        self::assertEquals(
            [new Reference(InfoStore::class), new Reference('twig'), new Reference('clock'), PhilAccessibilityInfoBundle::LAYOUT, 300],
            $page->getArguments(),
        );

        $organizer = $container->getDefinition(OrganizerController::class);
        self::assertTrue($organizer->isPublic());
        self::assertTrue($organizer->hasTag('controller.service_arguments'));
        self::assertEquals(
            [
                new Reference(InfoStore::class),
                null,
                new Reference('twig'),
                PhilAccessibilityInfoBundle::LAYOUT,
                'ROLE_ADMIN',
                new Reference('security.authorization_checker', ContainerInterface::NULL_ON_INVALID_REFERENCE),
            ],
            $organizer->getArguments(),
        );
    }

    public function testTheOptionsReachTheServices(): void
    {
        $container = $this->load([[
            'connection' => 'events',
            'clock' => 'app.clock',
            'layout' => 'base.html.twig',
            'cache_max_age' => 0,
            'organizer' => ['attribute' => 'ORGANIZE'],
            'access_needs' => ['kms' => 'app.kms', 'key_id' => 'needs'],
        ]]);

        self::assertEquals([new Reference('doctrine.dbal.events_connection')], $container->getDefinition(DbalInfoStore::class)->getArguments());
        self::assertEquals([new Reference('doctrine.dbal.events_connection')], $container->getDefinition(AccessibilityInfoSchemaListener::class)->getArguments());
        self::assertSame(
            [['event' => 'postGenerateSchema', 'connection' => 'events']],
            $container->getDefinition(AccessibilityInfoSchemaListener::class)->getTag('doctrine.event_listener'),
        );
        self::assertEquals([new Reference(InfoStore::class), new Reference('twig'), new Reference('app.clock'), 'base.html.twig', 0], $container->getDefinition(PageController::class)->getArguments());
        self::assertEquals(new Reference(AccessNeedsVault::class), $container->getDefinition(OrganizerController::class)->getArgument(1));
        self::assertSame('ORGANIZE', $container->getDefinition(OrganizerController::class)->getArgument(4));

        self::assertSame(KeyManagementSealer::class, (string) $container->getAlias(AccessNeedsSealer::class));
        self::assertEquals([new Reference('app.kms'), 'needs'], $container->getDefinition(KeyManagementSealer::class)->getArguments());
        self::assertSame(DbalAccessNeedsStore::class, (string) $container->getAlias(AccessNeedsStore::class));
        self::assertEquals([new Reference('doctrine.dbal.events_connection')], $container->getDefinition(DbalAccessNeedsStore::class)->getArguments());
        self::assertTrue($container->getDefinition(AccessNeedsVault::class)->isPublic());
        self::assertEquals([new Reference(AccessNeedsStore::class), new Reference(AccessNeedsSealer::class)], $container->getDefinition(AccessNeedsVault::class)->getArguments());
    }

    public function testThePrivacyPartFollowsTheAccessNeeds(): void
    {
        $privacy = $this->load([['access_needs' => ['sealer' => 'app.sealer', 'enabled' => true]]])->getDefinition(AccessNeedsPrivacy::class);

        self::assertEquals([new Reference(AccessNeedsVault::class)], $privacy->getArguments());
        self::assertSame(['phil_privacy.exporter' => [[]], 'phil_privacy.eraser' => [[]]], $privacy->getTags());
        self::assertFalse($this->load([[]])->hasDefinition(AccessNeedsPrivacy::class));
    }

    public function testTheMemoryStoreKeepsNoTable(): void
    {
        $container = $this->load([['store' => 'memory', 'access_needs' => ['sealer' => 'app.sealer', 'kms' => 'app.kms', 'key_id' => 'needs']]]);

        self::assertTrue($container->hasDefinition(InMemoryInfoStore::class));
        self::assertTrue($container->hasDefinition(InMemoryAccessNeedsStore::class));

        self::assertSame(InMemoryInfoStore::class, (string) $container->getAlias(InfoStore::class));
        self::assertTrue($container->getAlias(InfoStore::class)->isPublic());
        self::assertSame(InMemoryAccessNeedsStore::class, (string) $container->getAlias(AccessNeedsStore::class));
        self::assertFalse($container->hasDefinition(AccessibilityInfoSchemaListener::class));
        self::assertFalse($container->hasDefinition(DbalInfoStore::class));
        self::assertSame('app.sealer', (string) $container->getAlias(AccessNeedsSealer::class));
        self::assertFalse($container->hasDefinition(KeyManagementSealer::class));
    }

    /**
     * @return iterable<string, array{array<string, mixed>}>
     */
    public static function unsealed(): iterable
    {
        yield 'nothing named' => [[]];
        yield 'a KMS without its key' => [['kms' => 'app.kms']];
        yield 'a key without its KMS' => [['key_id' => 'needs']];
    }

    /**
     * @param array<string, mixed> $accessNeeds
     */
    #[DataProvider('unsealed')]
    public function testTheAccessNeedsAreNeverKeptUnsealed(array $accessNeeds): void
    {
        $this->expectException(InvalidConfigurationException::class);
        $this->expectExceptionMessageIsOrContains('phil_accessibility_info.access_needs seals the needs');

        $this->load([['access_needs' => ['enabled' => true, ...$accessNeeds]]]);
    }

    public function testTheDoctrineStoreCanBeNamed(): void
    {
        self::assertSame(DbalInfoStore::class, (string) $this->load([['store' => 'doctrine']])->getAlias(InfoStore::class));
    }

    public function testTheCacheAgeIsNotNegative(): void
    {
        $this->expectException(InvalidConfigurationException::class);

        $this->load([['cache_max_age' => -1]]);
    }

    public function testTheAlias(): void
    {
        self::assertSame('phil_accessibility_info', $this->extension()->getAlias());
    }

    public function testTheRecipeLeavesTheAttributeOfTheOrganiserPageToItsDefault(): void
    {
        self::assertSame(
            ['phil_accessibility_info' => null],
            Yaml::parseFile(__DIR__.'/../../recipe/0.1/config/packages/phil_accessibility_info.yaml'),
        );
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
        $extension = new PhilAccessibilityInfoBundle()->getContainerExtension();
        self::assertInstanceOf(ExtensionInterface::class, $extension);

        return $extension;
    }
}
