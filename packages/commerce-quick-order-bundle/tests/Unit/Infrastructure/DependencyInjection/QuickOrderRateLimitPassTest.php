<?php

declare(strict_types=1);

namespace Phil\CommerceQuickOrderBundle\Tests\Unit\Infrastructure\DependencyInjection;

use LogicException;
use Phil\CommerceQuickOrderBundle\Infrastructure\DependencyInjection\QuickOrderRateLimitPass;
use Phil\CommerceQuickOrderBundle\Infrastructure\RateLimit\RateLimitThrottle;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Definition;

#[CoversClass(QuickOrderRateLimitPass::class)]
final class QuickOrderRateLimitPassTest extends TestCase
{
    public function testLimitersDeclaredPass(): void
    {
        $container = $this->container(['paste' => 'quick_order_paste', 'scan' => null], ['quick_order_paste', 'api']);

        new QuickOrderRateLimitPass()->process($container);

        self::assertTrue($container->hasDefinition(RateLimitThrottle::class));
    }

    public function testALimiterNotDeclaredStopsTheBuild(): void
    {
        $container = $this->container(['paste' => 'quick_order_paste', 'scan' => 'quick_order_scan'], ['quick_order_paste', 'api']);
        $container->register('nameless')->addTag(QuickOrderRateLimitPass::LIMITER_TAG);

        $this->expectException(LogicException::class);
        $this->expectExceptionMessageIs('phil_commerce_quick_order.rate_limits.scan names the limiter "quick_order_scan", which phil/rate-limit-bundle does not declare; it declares "api", "quick_order_paste".');

        new QuickOrderRateLimitPass()->process($container);
    }

    public function testTheMessageSaysWhenNoLimiterIsDeclared(): void
    {
        $this->expectExceptionMessageIs('phil_commerce_quick_order.rate_limits.paste names the limiter "quick_order_paste", which phil/rate-limit-bundle does not declare; it declares none.');

        new QuickOrderRateLimitPass()->process($this->container(['paste' => 'quick_order_paste', 'scan' => null], []));
    }

    public function testWithoutLimitsNothingIsChecked(): void
    {
        $container = new ContainerBuilder();

        new QuickOrderRateLimitPass()->process($container);

        self::assertFalse($container->hasDefinition(RateLimitThrottle::class));
    }

    /**
     * @param array<string, string|null> $limiters
     * @param list<string>               $declared
     */
    private function container(array $limiters, array $declared): ContainerBuilder
    {
        $container = new ContainerBuilder();
        $container->setDefinition(RateLimitThrottle::class, new Definition(RateLimitThrottle::class, [null, null, $limiters]));

        foreach ($declared as $name) {
            $container->register('limiter.'.$name)->addTag(QuickOrderRateLimitPass::LIMITER_TAG, ['name' => $name]);
        }

        return $container;
    }
}
