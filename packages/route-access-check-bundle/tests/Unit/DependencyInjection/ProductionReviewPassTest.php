<?php

declare(strict_types=1);

namespace Phil\RouteAccessCheckBundle\Tests\Unit\DependencyInjection;

use Phil\RouteAccessCheck\Production\ProductionSettings;
use Phil\RouteAccessCheckBundle\Infrastructure\DependencyInjection\ProductionReviewPass;
use Phil\RouteAccessCheckBundle\Infrastructure\DependencyInjection\ProductionSettingsFactory;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use stdClass;
use Symfony\Component\DependencyInjection\ContainerBuilder;

#[CoversClass(ProductionReviewPass::class)]
#[CoversClass(ProductionSettingsFactory::class)]
final class ProductionReviewPassTest extends TestCase
{
    public function testTheProfilerAndTheTrustedProxiesReachTheSettings(): void
    {
        $container = $this->container();
        $container->register('profiler', stdClass::class);
        $container->setParameter('kernel.trusted_proxies', ' 10.0.0.1 ,, 0.0.0.0/0');
        new ProductionReviewPass()->process($container);

        self::assertSame([true, '%kernel.trusted_proxies%'], \array_slice($container->getDefinition(ProductionSettings::class)->getArguments(), 1, 2));
        self::assertEquals(new ProductionSettings(false, true, ['10.0.0.1', '0.0.0.0/0'], '/app/public'), $this->settings($container));
    }

    public function testWithoutProfilerNorProxies(): void
    {
        $container = $this->container();
        $container->getDefinition(ProductionSettings::class)->replaceArgument(1, true)->replaceArgument(2, 'stale');
        new ProductionReviewPass()->process($container);

        self::assertEquals(new ProductionSettings(false, false, [], '/app/public'), $this->settings($container));
    }

    public function testAListOfProxiesIsKept(): void
    {
        self::assertSame(['10.0.0.1', '::1'], ProductionSettingsFactory::create(true, false, ['10.0.0.1', ' ', ' ::1'], null)->trustedProxies);
    }

    public function testNothingIsDoneWithoutTheReview(): void
    {
        $container = new ContainerBuilder();
        new ProductionReviewPass()->process($container);

        self::assertFalse($container->hasDefinition(ProductionSettings::class));
    }

    private function container(): ContainerBuilder
    {
        $container = new ContainerBuilder();
        $container->setParameter('kernel.debug', false);
        $container->register(ProductionSettings::class, ProductionSettings::class)
            ->setFactory([ProductionSettingsFactory::class, 'create'])
            ->setArguments(['%kernel.debug%', false, '', '/app/public'])
            ->setPublic(true);

        return $container;
    }

    private function settings(ContainerBuilder $container): ProductionSettings
    {
        $container->compile(true);
        $settings = $container->get(ProductionSettings::class);
        self::assertInstanceOf(ProductionSettings::class, $settings);

        return $settings;
    }
}
