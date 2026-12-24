<?php

declare(strict_types=1);

namespace Phil\CommercePaymentPlansBundle\Tests\Unit;

use DateTimeImmutable;
use Phil\CommerceBundle\Application\DeferredSales;
use Phil\CommerceBundle\Application\OrderLifecycle;
use Phil\CommerceBundle\Application\Payments;
use Phil\CommerceBundle\Domain\Exception\OrderLocked;
use Phil\CommerceBundle\Domain\Order\OrderState;
use Phil\CommerceBundle\Domain\Repository\PaymentRepository;
use Phil\CommerceBundle\PhilCommerceBundle;
use Phil\CommercePaymentPlansBundle\Application\ConfiguredTerms;
use Phil\CommercePaymentPlansBundle\Application\PaymentPlans;
use Phil\CommercePaymentPlansBundle\Domain\Contract\PaymentPlanRepository;
use Phil\CommercePaymentPlansBundle\Domain\Exception\PaymentPlanRefused;
use Phil\CommercePaymentPlansBundle\Infrastructure\Doctrine\DbalPaymentPlans;
use Phil\CommercePaymentPlansBundle\Infrastructure\Doctrine\SchemaListener;
use Phil\CommercePaymentPlansBundle\Infrastructure\InMemory\InMemoryPaymentPlans;
use Phil\CommercePaymentPlansBundle\PhilCommercePaymentPlansBundle;
use Phil\CommercePaymentPlansBundle\Tests\Fixtures\Commerce;
use Phil\CommercePaymentPlansBundle\Tests\Fixtures\Orders;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Config\Definition\Exception\InvalidConfigurationException;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\DependencyInjection\Extension\ExtensionInterface;
use Symfony\Component\DependencyInjection\Reference;

#[CoversClass(PhilCommercePaymentPlansBundle::class)]
final class PhilCommercePaymentPlansBundleTest extends TestCase
{
    public function testTheDefaults(): void
    {
        $container = $this->load([]);

        self::assertTrue($container->getParameter('phil_commerce_payment_plans.enabled'));
        self::assertSame([[]], [$container->getDefinition(ConfiguredTerms::class)->getArgument(0)]);
        self::assertSame(DbalPaymentPlans::class, (string) $container->getAlias(PaymentPlanRepository::class));
        self::assertTrue($container->getAlias(PaymentPlanRepository::class)->isPublic());
        self::assertEquals([new Reference('doctrine.dbal.default_connection')], $container->getDefinition(DbalPaymentPlans::class)->getArguments());
        self::assertSame([['event' => 'postGenerateSchema', 'connection' => 'default']], $container->getDefinition(SchemaListener::class)->getTag('doctrine.event_listener'));
        self::assertEquals([new Reference('doctrine.dbal.default_connection')], $container->getDefinition(SchemaListener::class)->getArguments());
        self::assertFalse($container->hasDefinition(InMemoryPaymentPlans::class));
        self::assertEquals([
            new Reference(PaymentPlanRepository::class),
            new Reference(ConfiguredTerms::class),
            new Reference(DeferredSales::class),
            new Reference(Payments::class),
            new Reference(PaymentRepository::class),
            new Reference('event_dispatcher', ContainerInterface::NULL_ON_INVALID_REFERENCE),
        ], $container->getDefinition(PaymentPlans::class)->getArguments());
        self::assertTrue($container->getDefinition(PaymentPlans::class)->isPublic());
        self::assertSame([[]], $container->getDefinition(PaymentPlans::class)->getTag(PhilCommerceBundle::FROZEN_ORDERS_TAG));
    }

    public function testTheCoreRefusesToChangeAnOrderWhosePlanIsActive(): void
    {
        $container = $this->withTheCore();
        $plans = $container->get(PaymentPlans::class);
        $lifecycle = $container->get(OrderLifecycle::class);
        self::assertInstanceOf(PaymentPlans::class, $plans);
        self::assertInstanceOf(OrderLifecycle::class, $lifecycle);
        $at = new DateTimeImmutable('2026-12-01 10:00:00');
        $order = Orders::placed('1', 10_000, $at);
        $plans->open($order, 'three_months', $at);

        try {
            $lifecycle->reopen($order, $at);
            self::fail('The core reopened an order paid in instalments.');
        } catch (OrderLocked) {
            self::assertSame(OrderState::Placed, $order->state());
        }

        $plans->cancel('1', $at);
        $lifecycle->reopen($order, $at);

        self::assertSame(OrderState::Cart, $order->state());
    }

    public function testAnotherConnection(): void
    {
        $container = $this->load([['connection' => 'shop']]);

        self::assertEquals([new Reference('doctrine.dbal.shop_connection')], $container->getDefinition(DbalPaymentPlans::class)->getArguments());
        self::assertSame([['event' => 'postGenerateSchema', 'connection' => 'shop']], $container->getDefinition(SchemaListener::class)->getTag('doctrine.event_listener'));
    }

    public function testTheDoctrineStoreNamed(): void
    {
        self::assertSame(DbalPaymentPlans::class, (string) $this->load([['store' => 'doctrine']])->getAlias(PaymentPlanRepository::class));
    }

    public function testAMinimumWrittenAsTextStaysAsItIs(): void
    {
        $terms = $this->load([['plans' => ['t' => ['instalments' => 2, 'currency' => 'CAD', 'minimum' => '150.00']]]])->getDefinition(ConfiguredTerms::class)->getArgument(0);

        self::assertIsArray($terms);
        self::assertIsArray($terms['t'] ?? null);
        self::assertSame('150.00', $terms['t']['minimum'] ?? null);
    }

    public function testTheNameOfTheTermsKeepsItsHyphens(): void
    {
        $terms = $this->load([['plans' => ['three-months' => ['instalments' => 3, 'currency' => 'CAD']]]])->getDefinition(ConfiguredTerms::class)->getArgument(0);

        self::assertIsArray($terms);
        self::assertSame(['three-months'], array_keys($terms));
    }

    public function testTheMemoryStore(): void
    {
        $container = $this->load([['store' => 'memory']]);

        self::assertSame(InMemoryPaymentPlans::class, (string) $container->getAlias(PaymentPlanRepository::class));
        self::assertTrue($container->getAlias(PaymentPlanRepository::class)->isPublic());
        self::assertSame([['method' => 'reset']], $container->getDefinition(InMemoryPaymentPlans::class)->getTag('kernel.reset'));
        self::assertFalse($container->hasDefinition(DbalPaymentPlans::class));
        self::assertFalse($container->hasDefinition(SchemaListener::class));
    }

    public function testTheTermsOfTheConfiguration(): void
    {
        $terms = $this->load([['plans' => [
            'three_months' => ['instalments' => 3, 'currency' => 'CAD', 'minimum' => 150, 'deadline' => '2027-06-30'],
            'weekly' => ['instalments' => 4, 'interval' => 'P1W', 'currency' => 'CAD', 'minimum' => 99.5, 'grace_days' => 0],
        ]]])->getDefinition(ConfiguredTerms::class)->getArgument(0);

        self::assertEquals([
            'three_months' => ['instalments' => 3, 'currency' => 'CAD', 'minimum' => '150', 'deadline' => '2027-06-30', 'interval' => 'P1M', 'grace_days' => 7],
            'weekly' => ['instalments' => 4, 'interval' => 'P1W', 'currency' => 'CAD', 'minimum' => '99.5', 'grace_days' => 0, 'deadline' => null],
        ], $terms);
    }

    public function testTheMinimumIsZeroByDefault(): void
    {
        $terms = $this->load([['plans' => ['t' => ['instalments' => 2, 'currency' => 'CAD']]]])->getDefinition(ConfiguredTerms::class)->getArgument(0);

        self::assertIsArray($terms);
        self::assertIsArray($terms['t'] ?? null);
        self::assertSame('0', $terms['t']['minimum'] ?? null);
    }

    public function testTermsTheConfigurationGetsWrongStopTheContainer(): void
    {
        $this->expectException(PaymentPlanRefused::class);

        $this->load([['plans' => ['t' => ['instalments' => 3, 'interval' => 'P1H', 'currency' => 'CAD']]]]);
    }

    public function testTheCountIsBounded(): void
    {
        $this->expectException(InvalidConfigurationException::class);

        $this->load([['plans' => ['t' => ['instalments' => 25, 'currency' => 'CAD']]]]);
    }

    public function testTheCountIsAtLeastTwo(): void
    {
        $this->expectException(InvalidConfigurationException::class);

        $this->load([['plans' => ['t' => ['instalments' => 1, 'currency' => 'CAD']]]]);
    }

    public function testTheCorrectionPeriodIsBounded(): void
    {
        $this->expectException(InvalidConfigurationException::class);

        $this->load([['plans' => ['t' => ['instalments' => 3, 'currency' => 'CAD', 'grace_days' => 61]]]]);
    }

    public function testTheCorrectionPeriodIsNotNegative(): void
    {
        $this->expectException(InvalidConfigurationException::class);

        $this->load([['plans' => ['t' => ['instalments' => 3, 'currency' => 'CAD', 'grace_days' => -1]]]]);
    }

    public function testDisabled(): void
    {
        $container = $this->load([['enabled' => false]]);

        self::assertFalse($container->getParameter('phil_commerce_payment_plans.enabled'));
        self::assertFalse($container->hasDefinition(PaymentPlans::class));
        self::assertFalse($container->hasAlias(PaymentPlanRepository::class));
    }

    public function testTheAlias(): void
    {
        self::assertSame('phil_commerce_payment_plans', $this->extension()->getAlias());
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

    /**
     * The container of the core and of this bundle, compiled, the core's storage kept in memory.
     */
    private function withTheCore(): ContainerBuilder
    {
        $container = $this->load([['store' => 'memory', 'plans' => ['three_months' => ['instalments' => 3, 'currency' => 'CAD']]]]);
        $container->setParameter('kernel.bundles', []);

        $core = new PhilCommerceBundle();
        $extension = $core->getContainerExtension();
        self::assertInstanceOf(ExtensionInterface::class, $extension);
        $core->build($container);
        $extension->load([], $container);

        $container->register(Commerce::class, Commerce::class);
        $container->setAlias(PaymentRepository::class, Commerce::class);
        $container->register(Payments::class, Payments::class)->setArguments([[], new Reference(PaymentRepository::class)]);
        $container->register(DeferredSales::class, DeferredSales::class)->setArguments([new Reference(Commerce::class), new Reference(Payments::class), []]);
        $container->compile(true);

        return $container;
    }

    private function extension(): ExtensionInterface
    {
        $extension = new PhilCommercePaymentPlansBundle()->getContainerExtension();
        self::assertInstanceOf(ExtensionInterface::class, $extension);

        return $extension;
    }
}
