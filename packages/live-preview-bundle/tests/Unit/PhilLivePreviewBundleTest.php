<?php

declare(strict_types=1);

namespace Phil\LivePreviewBundle\Tests\Unit;

use Override;
use Phil\AccessibilityCheck\AccessibilityChecker;
use Phil\LivePreviewBundle\Application\Contract\PreviewAccess;
use Phil\LivePreviewBundle\Application\Contract\PreviewCheck;
use Phil\LivePreviewBundle\Application\Contract\PreviewTarget;
use Phil\LivePreviewBundle\Application\PageChecks;
use Phil\LivePreviewBundle\Application\PreviewMarkers;
use Phil\LivePreviewBundle\Application\Previews;
use Phil\LivePreviewBundle\Application\PreviewTargets;
use Phil\LivePreviewBundle\Infrastructure\Check\AccessibilityPreviewCheck;
use Phil\LivePreviewBundle\Infrastructure\Check\TitlePreviewCheck;
use Phil\LivePreviewBundle\Infrastructure\DependencyInjection\LivePreviewServices;
use Phil\LivePreviewBundle\Infrastructure\Http\FrameController;
use Phil\LivePreviewBundle\Infrastructure\Http\PreviewController;
use Phil\LivePreviewBundle\Infrastructure\Security\SecurityPreviewAccess;
use Phil\LivePreviewBundle\Infrastructure\Twig\LivePreviewExtension;
use Phil\LivePreviewBundle\Infrastructure\Twig\PreviewPanel;
use Phil\LivePreviewBundle\PhilLivePreviewBundle;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Config\Definition\Exception\InvalidConfigurationException;
use Symfony\Component\DependencyInjection\Argument\TaggedIteratorArgument;
use Symfony\Component\DependencyInjection\ChildDefinition;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\DependencyInjection\Extension\Extension;
use Symfony\Component\DependencyInjection\Extension\ExtensionInterface;
use Symfony\Component\DependencyInjection\Extension\PrependExtensionInterface;
use Symfony\Component\DependencyInjection\Reference;

#[CoversClass(LivePreviewServices::class)]
#[CoversClass(PhilLivePreviewBundle::class)]
final class PhilLivePreviewBundleTest extends TestCase
{
    public function testTheDefaults(): void
    {
        $container = $this->load([]);

        self::assertSame('phil_live_preview', $this->extension()->getAlias());
        self::assertTrue($container->getParameter('phil_live_preview.enabled'));
        self::assertEquals(
            [new Reference('security.authorization_checker', ContainerInterface::NULL_ON_INVALID_REFERENCE), 'EDIT'],
            $container->getDefinition(SecurityPreviewAccess::class)->getArguments(),
        );
        self::assertEquals([new Reference(Previews::class), 1_048_576, 2000], $container->getDefinition(PreviewController::class)->getArguments());
        self::assertEquals([
            new Reference(PreviewTargets::class),
            new Reference('router'),
            new Reference('translator'),
            [
                'phone' => ['label' => null, 'width' => 390, 'height' => 844],
                'tablet' => ['label' => null, 'width' => 820, 'height' => 1180],
                'desktop' => ['label' => null, 'width' => 1280, 'height' => 800],
            ],
            400,
        ], $container->getDefinition(PreviewPanel::class)->getArguments());
        self::assertEquals([new Reference('translator'), 10, 60], $container->getDefinition(TitlePreviewCheck::class)->getArguments());
    }

    public function testTheServices(): void
    {
        $container = $this->load([]);

        self::assertSame(SecurityPreviewAccess::class, (string) $container->getAlias(PreviewAccess::class));
        self::assertTrue($container->hasDefinition(PreviewMarkers::class));
        self::assertEquals([new TaggedIteratorArgument('phil_live_preview.target')], $container->getDefinition(PreviewTargets::class)->getArguments());
        self::assertEquals([
            new Reference(PreviewTargets::class),
            new Reference(PreviewAccess::class),
            new Reference(PreviewMarkers::class),
            new Reference(PageChecks::class),
        ], $container->getDefinition(Previews::class)->getArguments());
        self::assertEquals([
            new TaggedIteratorArgument('phil_live_preview.check'),
            new Reference('translator'),
            new Reference('logger', ContainerInterface::NULL_ON_INVALID_REFERENCE),
        ], $container->getDefinition(PageChecks::class)->getArguments());
        self::assertEquals([new Reference('phil_live_preview.accessibility_checker'), new Reference('translator')], $container->getDefinition(AccessibilityPreviewCheck::class)->getArguments());
        self::assertSame(AccessibilityChecker::class, $container->getDefinition('phil_live_preview.accessibility_checker')->getClass());
        self::assertEquals([new Reference(PreviewMarkers::class)], $container->getDefinition(LivePreviewExtension::class)->getArguments());

        $tags = [];

        foreach ($container->getDefinitions() as $id => $definition) {
            if ([] !== $definition->getTags()) {
                $tags[$id] = [$definition->getTags(), $definition->isPublic()];
            }
        }

        ksort($tags);
        self::assertSame([
            PageChecks::class => [['monolog.logger' => [['channel' => 'phil_live_preview']]], false],
            AccessibilityPreviewCheck::class => [['phil_live_preview.check' => [[]]], false],
            TitlePreviewCheck::class => [['phil_live_preview.check' => [[]]], false],
            FrameController::class => [['controller.service_arguments' => [[]]], true],
            PreviewController::class => [['controller.service_arguments' => [[]]], true],
            LivePreviewExtension::class => [['twig.extension' => [[]]], false],
            PreviewPanel::class => [['twig.runtime' => [[]]], false],
        ], $tags);

        $autoconfigured = array_map(static fn (ChildDefinition $definition): array => $definition->getTags(), $container->getAutoconfiguredInstanceof());
        self::assertSame([PreviewTarget::class => ['phil_live_preview.target' => [[]]], PreviewCheck::class => ['phil_live_preview.check' => [[]]]], $autoconfigured);
    }

    public function testEveryOptionReachesItsService(): void
    {
        $container = $this->load([[
            'attribute' => 'VIEW',
            'debounce' => 100,
            'max_bytes' => 1024,
            'max_fields' => 1,
            'devices' => ['watch' => ['label' => 'Watch', 'width' => 120, 'height' => 7680]],
            'checks' => ['accessibility' => false, 'title' => ['min' => 5, 'max' => 5]],
        ]]);

        self::assertSame('VIEW', $container->getDefinition(SecurityPreviewAccess::class)->getArgument(1));
        self::assertSame([1024, 1], [$container->getDefinition(PreviewController::class)->getArgument(1), $container->getDefinition(PreviewController::class)->getArgument(2)]);
        self::assertSame(['watch' => ['label' => 'Watch', 'width' => 120, 'height' => 7680]], $container->getDefinition(PreviewPanel::class)->getArgument(3));
        self::assertSame(100, $container->getDefinition(PreviewPanel::class)->getArgument(4));
        self::assertSame([5, 5], \array_slice(array_values($container->getDefinition(TitlePreviewCheck::class)->getArguments()), 1));
        self::assertFalse($container->has(AccessibilityPreviewCheck::class));
        self::assertFalse($this->load([['checks' => ['title' => false]]])->has(TitlePreviewCheck::class));
    }

    /**
     * @param array<string, mixed> $highest
     */
    #[DataProvider('highest')]
    public function testTheHighestValuesAreAccepted(array $highest): void
    {
        self::assertTrue($this->load([$highest])->has(Previews::class));
    }

    /**
     * @return iterable<string, array{array<string, mixed>}>
     */
    public static function highest(): iterable
    {
        yield 'debounce' => [['debounce' => 10_000]];
        yield 'max_bytes' => [['max_bytes' => 16_777_216]];
        yield 'max_fields' => [['max_fields' => 10_000]];
        yield 'width' => [['devices' => ['a' => ['width' => 7680, 'height' => 120]]]];
        yield 'title' => [['checks' => ['title' => ['min' => 1, 'max' => 1000]]]];
        yield 'title, both' => [['checks' => ['title' => ['min' => 1000, 'max' => 1000]]]];
        yield 'title, the shortest' => [['checks' => ['title' => ['min' => 1, 'max' => 1]]]];
    }

    /**
     * @param array<string, mixed> $config
     */
    #[DataProvider('refused')]
    public function testAnOptionOutOfItsBoundsIsRefused(array $config, string $message): void
    {
        $this->expectException(InvalidConfigurationException::class);
        $this->expectExceptionMessageIsOrContains($message);
        $this->load([$config]);
    }

    /**
     * @return iterable<string, array{array<string, mixed>, string}>
     */
    public static function refused(): iterable
    {
        yield 'no attribute' => [['attribute' => ''], 'phil_live_preview.attribute'];
        yield 'a null attribute' => [['attribute' => null], 'phil_live_preview.attribute'];

        foreach (['debounce' => [99, 10_001], 'max_bytes' => [1023, 16_777_217], 'max_fields' => [0, 10_001]] as $option => $values) {
            foreach ($values as $value) {
                yield $option.' '.$value => [[$option => $value], 'phil_live_preview.'.$option];
            }
        }

        foreach (['width', 'height'] as $side) {
            $size = ['width' => 200, 'height' => 200];

            foreach ([119, 7681] as $value) {
                yield $side.' '.$value => [['devices' => ['a' => [$side => $value] + $size]], 'phil_live_preview.devices.a.'.$side];
            }

            unset($size[$side]);
            yield 'no '.$side => [['devices' => ['a' => $size]], '"'.$side.'"'];
        }

        foreach (['min', 'max'] as $bound) {
            foreach ([0, 1001] as $value) {
                yield 'title '.$bound.' '.$value => [['checks' => ['title' => [$bound => $value]]], 'phil_live_preview.checks.title.'.$bound];
            }
        }

        yield 'a shortest title longer than the longest' => [['checks' => ['title' => ['min' => 61]]], 'The shortest title expected is longer than the longest one'];
    }

    public function testDisabledItRegistersNothing(): void
    {
        $container = $this->load([['enabled' => false]]);

        self::assertFalse($container->getParameter('phil_live_preview.enabled'));
        self::assertSame(['service_container'], array_keys($container->getDefinitions()));
        self::assertSame([], $container->getAutoconfiguredInstanceof());
    }

    public function testTheControllerAndTheStylesheetAreGivenToAssetMapperWhenItsBundleIsThere(): void
    {
        $extension = $this->extension();
        self::assertInstanceOf(PrependExtensionInterface::class, $extension);
        $without = $this->container();
        $extension->prepend($without);
        self::assertSame([], $without->getExtensionConfig('asset_mapper'));

        $with = $this->container();
        $with->registerExtension(new class extends Extension {
            #[Override]
            public function load(array $configs, ContainerBuilder $container): void
            {
            }

            #[Override]
            public function getAlias(): string
            {
                return 'asset_mapper';
            }
        });
        $extension->prepend($with);
        self::assertSame([['paths' => [
            PhilLivePreviewBundle::CONTROLLERS_DIR => '@phil/live-preview-bundle',
            PhilLivePreviewBundle::STYLES_DIR => 'phil-live-preview',
        ]]], $with->getExtensionConfig('asset_mapper'));
        self::assertFileExists(PhilLivePreviewBundle::CONTROLLERS_DIR.'/live_preview_controller.js');
        self::assertFileExists(PhilLivePreviewBundle::STYLES_DIR.'/live-preview.css');
    }

    /**
     * @param list<array<string, mixed>> $configs
     */
    private function load(array $configs): ContainerBuilder
    {
        $container = $this->container();
        $this->extension()->load($configs, $container);

        return $container;
    }

    private function container(): ContainerBuilder
    {
        $container = new ContainerBuilder();
        $container->setParameter('kernel.environment', 'test');
        $container->setParameter('kernel.build_dir', sys_get_temp_dir());

        return $container;
    }

    private function extension(): ExtensionInterface
    {
        $extension = new PhilLivePreviewBundle()->getContainerExtension();
        self::assertInstanceOf(ExtensionInterface::class, $extension);

        return $extension;
    }
}
