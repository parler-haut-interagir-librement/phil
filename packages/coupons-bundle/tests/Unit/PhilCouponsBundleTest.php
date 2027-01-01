<?php

declare(strict_types=1);

namespace Phil\CouponsBundle\Tests\Unit;

use Phil\CommerceBundle\Domain\Event\OrderPurchased;
use Phil\CouponsBundle\Application\Batches;
use Phil\CouponsBundle\Application\Coupons;
use Phil\CouponsBundle\Application\Distributions;
use Phil\CouponsBundle\Application\Imports;
use Phil\CouponsBundle\Application\NextOrderCoupons;
use Phil\CouponsBundle\Domain\CodeFormat;
use Phil\CouponsBundle\Domain\Contract\CouponDeliveries;
use Phil\CouponsBundle\Domain\Contract\CouponStore;
use Phil\CouponsBundle\Infrastructure\Commerce\NextOrderOnPurchase;
use Phil\CouponsBundle\Infrastructure\Console\GenerateCommand;
use Phil\CouponsBundle\Infrastructure\Console\ImportCommand;
use Phil\CouponsBundle\Infrastructure\Console\SendCommand;
use Phil\CouponsBundle\Infrastructure\Doctrine\CouponSchemaListener;
use Phil\CouponsBundle\Infrastructure\Doctrine\DbalCouponDeliveries;
use Phil\CouponsBundle\Infrastructure\Doctrine\DbalCouponStore;
use Phil\CouponsBundle\Infrastructure\Http\CouponLinkListener;
use Phil\CouponsBundle\Infrastructure\Http\PendingCoupon;
use Phil\CouponsBundle\Infrastructure\Memory\InMemoryCouponDeliveries;
use Phil\CouponsBundle\Infrastructure\Memory\InMemoryCouponStore;
use Phil\CouponsBundle\Infrastructure\Notifications\CouponSubjects;
use Phil\CouponsBundle\Infrastructure\Notifications\NotificationsCouponSender;
use Phil\CouponsBundle\PhilCouponsBundle;
use Phil\NotificationsBundle\Application\Notifications;
use Phil\NotificationsBundle\PhilNotificationsBundle;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use Psr\Clock\ClockInterface;
use Symfony\Component\Config\Definition\Exception\InvalidConfigurationException;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\DependencyInjection\Extension\ExtensionInterface;
use Symfony\Component\DependencyInjection\Extension\PrependExtensionInterface;
use Symfony\Component\DependencyInjection\Reference;

#[CoversClass(PhilCouponsBundle::class)]
final class PhilCouponsBundleTest extends TestCase
{
    public function testTheConfigurationIsEnabledByDefault(): void
    {
        self::assertTrue($this->load([])->getParameter('phil_coupons.enabled'));
    }

    public function testTheConfigurationCanBeDisabled(): void
    {
        $container = $this->load([['enabled' => false]]);

        self::assertFalse($container->getParameter('phil_coupons.enabled'));
        self::assertFalse($container->hasDefinition(Coupons::class));
        self::assertFalse($container->hasAlias(CouponStore::class));
    }

    public function testTheAlias(): void
    {
        self::assertSame('phil_coupons', $this->extension()->getAlias());
    }

    public function testTheDefaultsKeepTheCouponsInTheDefaultConnection(): void
    {
        $container = $this->load([]);

        self::assertSame(DbalCouponStore::class, (string) $container->getAlias(CouponStore::class));
        self::assertTrue($container->getAlias(CouponStore::class)->isPublic());
        self::assertEquals([new Reference('doctrine.dbal.default_connection')], $container->getDefinition(DbalCouponStore::class)->getArguments());
        self::assertEquals([new Reference('doctrine.dbal.default_connection')], $container->getDefinition(CouponSchemaListener::class)->getArguments());
        self::assertSame([['event' => 'postGenerateSchema', 'connection' => 'default']], $container->getDefinition(CouponSchemaListener::class)->getTag('doctrine.event_listener'));
        self::assertFalse($container->hasDefinition(InMemoryCouponStore::class));
        self::assertSame(DbalCouponDeliveries::class, (string) $container->getAlias(CouponDeliveries::class));
        self::assertTrue($container->getAlias(CouponDeliveries::class)->isPublic());
        self::assertEquals([new Reference('doctrine.dbal.default_connection'), new Reference(ClockInterface::class)], $container->getDefinition(DbalCouponDeliveries::class)->getArguments());

        $store = new Reference(CouponStore::class);
        $clock = new Reference(ClockInterface::class);
        self::assertEquals([$store, $clock], $container->getDefinition(Coupons::class)->getArguments());
        self::assertTrue($container->getDefinition(Coupons::class)->isPublic());
        self::assertEquals([$store, $clock], $container->getDefinition(Batches::class)->getArguments());
        self::assertTrue($container->getDefinition(Batches::class)->isPublic());
        self::assertSame(CodeFormat::class, $container->getDefinition('phil_coupons.next_order_format')->getClass());
        self::assertSame(['', 10], $container->getDefinition('phil_coupons.next_order_format')->getArguments());
        self::assertEquals([$store, new Reference(Batches::class), $clock, null, 90, new Reference('phil_coupons.next_order_format')], $container->getDefinition(NextOrderCoupons::class)->getArguments());
        self::assertTrue($container->getDefinition(NextOrderCoupons::class)->isPublic());
        self::assertEquals([new Reference('request_stack')], $container->getDefinition(PendingCoupon::class)->getArguments());
        self::assertTrue($container->getDefinition(PendingCoupon::class)->isPublic());
        self::assertEquals([new Reference(Batches::class)], $container->getDefinition(GenerateCommand::class)->getArguments());
        self::assertSame([['command' => 'phil:coupons:generate', 'description' => 'Generates a batch of promo codes for an offer']], $container->getDefinition(GenerateCommand::class)->getTag('console.command'));
        self::assertEquals([new Reference(PendingCoupon::class), 'coupon'], $container->getDefinition(CouponLinkListener::class)->getArguments());
        self::assertSame([['event' => 'kernel.request']], $container->getDefinition(CouponLinkListener::class)->getTag('kernel.event_listener'));
        self::assertEquals([$store, $clock], $container->getDefinition(Imports::class)->getArguments());
        self::assertTrue($container->getDefinition(Imports::class)->isPublic());
        self::assertEquals([new Reference(Imports::class)], $container->getDefinition(ImportCommand::class)->getArguments());
        self::assertSame([['command' => 'phil:coupons:import', 'description' => 'Imports promo codes for an offer from a CSV file']], $container->getDefinition(ImportCommand::class)->getTag('console.command'));
        self::assertFalse($container->hasDefinition(Distributions::class));
        self::assertFalse($container->hasDefinition(SendCommand::class));
        self::assertFalse($container->hasDefinition(NotificationsCouponSender::class));
        self::assertFalse($container->hasDefinition(CouponSubjects::class));
        self::assertFalse($container->hasDefinition(NextOrderOnPurchase::class));
    }

    public function testWithTheNotificationsTheCodesAreSentAsNotifications(): void
    {
        $container = $this->load([['link_parameter' => 'code', 'notifications' => ['route' => 'app_shop']]], ['PhilNotificationsBundle' => PhilNotificationsBundle::class]);

        self::assertEquals([new Reference(Notifications::class)], $container->getDefinition(NotificationsCouponSender::class)->getArguments());
        self::assertEquals([new Reference(CouponStore::class), new Reference('router', ContainerInterface::NULL_ON_INVALID_REFERENCE), 'app_shop', 'code'], $container->getDefinition(CouponSubjects::class)->getArguments());
        self::assertTrue($container->getDefinition(CouponSubjects::class)->isAutoconfigured());
        self::assertEquals([new Reference(CouponStore::class), new Reference(Batches::class), new Reference(NotificationsCouponSender::class), new Reference(CouponDeliveries::class)], $container->getDefinition(Distributions::class)->getArguments());
        self::assertTrue($container->getDefinition(Distributions::class)->isPublic());
        self::assertEquals([new Reference(Distributions::class)], $container->getDefinition(SendCommand::class)->getArguments());
        self::assertSame([['command' => 'phil:coupons:send', 'description' => 'Sends a promo code to each person of a list']], $container->getDefinition(SendCommand::class)->getTag('console.command'));
    }

    public function testBundlesThatAreNotAListSendNothing(): void
    {
        $container = new ContainerBuilder();
        $container->setParameter('kernel.bundles', 'PhilNotificationsBundle');
        $this->extension()->load([], $container);

        self::assertFalse($container->hasDefinition(NotificationsCouponSender::class));
    }

    public function testTheNotificationsCanBeTurnedOff(): void
    {
        $container = $this->load([['notifications' => false]], ['PhilNotificationsBundle' => PhilNotificationsBundle::class]);

        self::assertFalse($container->hasDefinition(NotificationsCouponSender::class));
        self::assertFalse($container->hasDefinition(Distributions::class));
    }

    public function testTheApplicationsSenderReplacesTheNotifications(): void
    {
        $container = $this->load([['sender' => 'app.coupon_sender', 'next_order' => ['offer' => 'thank-you']]], ['PhilNotificationsBundle' => PhilNotificationsBundle::class]);

        self::assertFalse($container->hasDefinition(NotificationsCouponSender::class));
        self::assertEquals(new Reference('app.coupon_sender'), $container->getDefinition(Distributions::class)->getArgument(2));
        self::assertEquals(new Reference('app.coupon_sender'), $container->getDefinition(NextOrderOnPurchase::class)->getArgument(1));
    }

    public function testAnOfferForTheNextOrderListensToThePaidOrders(): void
    {
        $container = $this->load([['next_order' => ['offer' => 'thank-you']]], ['PhilNotificationsBundle' => PhilNotificationsBundle::class]);

        self::assertEquals([new Reference(NextOrderCoupons::class), new Reference(NotificationsCouponSender::class), new Reference('logger', ContainerInterface::NULL_ON_INVALID_REFERENCE), new Reference(CouponDeliveries::class)], $container->getDefinition(NextOrderOnPurchase::class)->getArguments());
        self::assertSame([['event' => OrderPurchased::class]], $container->getDefinition(NextOrderOnPurchase::class)->getTag('kernel.event_listener'));
        self::assertNull($this->load([['next_order' => ['offer' => 'thank-you']]])->getDefinition(NextOrderOnPurchase::class)->getArgument(1));
        self::assertNull($this->load([['next_order' => ['offer' => 'thank-you', 'send' => false]]], ['PhilNotificationsBundle' => PhilNotificationsBundle::class])->getDefinition(NextOrderOnPurchase::class)->getArgument(1));
    }

    public function testTheCodeIsANotificationTypeOfItsOwn(): void
    {
        $extension = $this->extension();
        self::assertInstanceOf(PrependExtensionInterface::class, $extension);

        $container = new ContainerBuilder();
        $container->registerExtension(new PhilNotificationsBundle()->getContainerExtension() ?? self::fail('The notifications have no extension.'));

        $extension->prepend($container);
        self::assertSame([['types' => ['phil_coupons.code' => ['channels' => ['site', 'email'], 'digest' => false]]]], $container->getExtensionConfig('phil_notifications'));

        $alone = new ContainerBuilder();
        $extension->prepend($alone);
        self::assertSame([], $alone->getExtensionConfig('phil_notifications'));
    }

    public function testEveryOption(): void
    {
        $container = $this->load([[
            'connection' => 'shop',
            'link_parameter' => 'code',
            'next_order' => ['offer' => 'thank-you', 'valid_days' => 30, 'prefix' => 'MERCI', 'length' => 6],
        ]]);

        self::assertEquals([new Reference('doctrine.dbal.shop_connection')], $container->getDefinition(DbalCouponStore::class)->getArguments());
        self::assertSame([['event' => 'postGenerateSchema', 'connection' => 'shop']], $container->getDefinition(CouponSchemaListener::class)->getTag('doctrine.event_listener'));
        self::assertSame(['MERCI', 6], $container->getDefinition('phil_coupons.next_order_format')->getArguments());
        self::assertSame('thank-you', $container->getDefinition(NextOrderCoupons::class)->getArgument(3));
        self::assertSame(30, $container->getDefinition(NextOrderCoupons::class)->getArgument(4));
        self::assertSame('code', $container->getDefinition(CouponLinkListener::class)->getArgument(1));
    }

    public function testTheStoreInMemory(): void
    {
        $container = $this->load([['store' => 'memory']]);

        self::assertSame(InMemoryCouponStore::class, (string) $container->getAlias(CouponStore::class));
        self::assertTrue($container->getAlias(CouponStore::class)->isPublic());
        self::assertSame([['method' => 'reset']], $container->getDefinition(InMemoryCouponStore::class)->getTag('kernel.reset'));
        self::assertFalse($container->hasDefinition(DbalCouponStore::class));
        self::assertSame(InMemoryCouponDeliveries::class, (string) $container->getAlias(CouponDeliveries::class));
        self::assertTrue($container->getAlias(CouponDeliveries::class)->isPublic());
        self::assertSame([['method' => 'reset']], $container->getDefinition(InMemoryCouponDeliveries::class)->getTag('kernel.reset'));
        self::assertFalse($container->hasDefinition(CouponSchemaListener::class));
    }

    public function testTheStoreInDoctrineCanBeNamed(): void
    {
        self::assertSame(DbalCouponStore::class, (string) $this->load([['store' => 'doctrine']])->getAlias(CouponStore::class));
    }

    public function testNoLinkParameterReadsNoLink(): void
    {
        self::assertFalse($this->load([['link_parameter' => null]])->hasDefinition(CouponLinkListener::class));
    }

    /**
     * @param array<string, mixed> $config
     */
    #[TestWith([['store' => 'redis']])]
    #[TestWith([['connection' => '']])]
    #[TestWith([['next_order' => ['valid_days' => 0]]])]
    #[TestWith([['next_order' => ['length' => 3]]])]
    #[TestWith([['next_order' => ['length' => 33]]])]
    public function testAnOptionOutOfItsRangeIsRefused(array $config): void
    {
        $this->expectException(InvalidConfigurationException::class);

        $this->load([$config]);
    }

    public function testTheLimitsOfTheOptions(): void
    {
        $container = $this->load([['next_order' => ['valid_days' => 1, 'length' => 4]]]);
        self::assertSame(1, $container->getDefinition(NextOrderCoupons::class)->getArgument(4));
        self::assertSame(['', 4], $container->getDefinition('phil_coupons.next_order_format')->getArguments());
        self::assertSame(['', 32], $this->load([['next_order' => ['length' => 32]]])->getDefinition('phil_coupons.next_order_format')->getArguments());
    }

    /**
     * @param list<array<string, mixed>>  $configs
     * @param array<string, class-string> $bundles
     */
    private function load(array $configs, array $bundles = []): ContainerBuilder
    {
        $container = new ContainerBuilder();
        $container->setParameter('kernel.bundles', $bundles);
        $this->extension()->load($configs, $container);

        return $container;
    }

    private function extension(): ExtensionInterface
    {
        $extension = new PhilCouponsBundle()->getContainerExtension();
        self::assertInstanceOf(ExtensionInterface::class, $extension);

        return $extension;
    }
}
