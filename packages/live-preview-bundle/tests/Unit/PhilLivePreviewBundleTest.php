<?php

declare(strict_types=1);

namespace Phil\LivePreviewBundle\Tests\Unit;

use Phil\LivePreviewBundle\PhilLivePreviewBundle;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Extension\ExtensionInterface;

#[CoversClass(PhilLivePreviewBundle::class)]
final class PhilLivePreviewBundleTest extends TestCase
{
    public function testTheConfigurationIsEnabledByDefault(): void
    {
        self::assertTrue($this->load([])->getParameter('phil_live_preview.enabled'));
    }

    public function testTheConfigurationCanBeDisabled(): void
    {
        self::assertFalse($this->load([['enabled' => false]])->getParameter('phil_live_preview.enabled'));
    }

    public function testTheAlias(): void
    {
        self::assertSame('phil_live_preview', $this->extension()->getAlias());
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
        $extension = new PhilLivePreviewBundle()->getContainerExtension();
        self::assertInstanceOf(ExtensionInterface::class, $extension);

        return $extension;
    }
}
