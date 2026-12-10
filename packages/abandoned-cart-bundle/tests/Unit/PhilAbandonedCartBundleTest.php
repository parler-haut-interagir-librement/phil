<?php

declare(strict_types=1);

namespace Phil\AbandonedCartBundle\Tests\Unit;

use Phil\AbandonedCartBundle\Application\AbandonedCarts;
use Phil\AbandonedCartBundle\Application\OrderEndListener;
use Phil\AbandonedCartBundle\Application\Port\ReminderSender;
use Phil\AbandonedCartBundle\Application\Port\SubjectAddresses;
use Phil\AbandonedCartBundle\Application\ReminderConsents;
use Phil\AbandonedCartBundle\Domain\Contract\ConsentLedger;
use Phil\AbandonedCartBundle\Domain\Contract\WatchedCarts;
use Phil\AbandonedCartBundle\Domain\ReminderPolicy;
use Phil\AbandonedCartBundle\Domain\SenderIdentity;
use Phil\AbandonedCartBundle\Infrastructure\Console\PurgeCommand;
use Phil\AbandonedCartBundle\Infrastructure\Console\SweepCommand;
use Phil\AbandonedCartBundle\Infrastructure\Doctrine\AbandonedCartSchemaListener;
use Phil\AbandonedCartBundle\Infrastructure\Doctrine\DbalConsentLedger;
use Phil\AbandonedCartBundle\Infrastructure\Doctrine\DbalWatchedCarts;
use Phil\AbandonedCartBundle\Infrastructure\Memory\InMemoryConsentLedger;
use Phil\AbandonedCartBundle\Infrastructure\Memory\InMemoryWatchedCarts;
use Phil\AbandonedCartBundle\Infrastructure\Notifications\NotificationsReminderSender;
use Phil\AbandonedCartBundle\Infrastructure\Privacy\AbandonedCartPrivacy;
use Phil\AbandonedCartBundle\Infrastructure\Privacy\SubjectIsAddress;
use Phil\AbandonedCartBundle\PhilAbandonedCartBundle;
use Phil\CommerceBundle\Domain\Event\OrderCancelled;
use Phil\CommerceBundle\Domain\Event\OrderPurchased;
use Phil\CommerceBundle\Domain\Repository\OrderRepository;
use Phil\NotificationsBundle\Infrastructure\Mailer\MailerChannelSender;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use Psr\Clock\ClockInterface;
use Symfony\Component\Config\Definition\Exception\InvalidConfigurationException;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Extension\ExtensionInterface;
use Symfony\Component\DependencyInjection\Reference;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

#[CoversClass(PhilAbandonedCartBundle::class)]
final class PhilAbandonedCartBundleTest extends TestCase
{
    private const array SENDER = ['sender' => ['name' => 'Dice Shop', 'mailing_address' => '1 Main Street', 'contact' => 'https://shop.example/contact']];

    public function testTheDoctrineStoreAndTheDefaultPolicy(): void
    {
        $container = $this->load([self::SENDER]);

        self::assertTrue($container->getParameter('phil_abandoned_cart.enabled'));
        self::assertSame(DbalWatchedCarts::class, (string) $container->getAlias(WatchedCarts::class));
        self::assertSame(DbalConsentLedger::class, (string) $container->getAlias(ConsentLedger::class));
        self::assertTrue($container->getAlias(WatchedCarts::class)->isPublic());
        self::assertTrue($container->getAlias(ConsentLedger::class)->isPublic());
        self::assertEquals([new Reference('doctrine.dbal.default_connection')], $container->getDefinition(DbalWatchedCarts::class)->getArguments());
        self::assertEquals([new Reference('doctrine.dbal.default_connection')], $container->getDefinition(DbalConsentLedger::class)->getArguments());
        self::assertEquals([new Reference('doctrine.dbal.default_connection')], $container->getDefinition(AbandonedCartSchemaListener::class)->getArguments());
        self::assertSame([['event' => 'postGenerateSchema', 'connection' => 'default']], $container->getDefinition(AbandonedCartSchemaListener::class)->getTag('doctrine.event_listener'));
        self::assertSame([600, 7, 48, 90, 3], $container->getDefinition(ReminderPolicy::class)->getArguments());
        self::assertSame(['Dice Shop', '1 Main Street', 'https://shop.example/contact'], $container->getDefinition(SenderIdentity::class)->getArguments());
    }

    public function testTheServicesAreWiredTogether(): void
    {
        $container = $this->load([self::SENDER]);

        self::assertEquals([new Reference(ConsentLedger::class)], $container->getDefinition(ReminderConsents::class)->getArguments());
        self::assertTrue($container->getDefinition(ReminderConsents::class)->isPublic());
        self::assertEquals([
            new Reference(WatchedCarts::class),
            new Reference(OrderRepository::class),
            new Reference(ReminderConsents::class),
            new Reference(ReminderSender::class),
            new Reference(SenderIdentity::class),
            new Reference('lock.factory'),
            new Reference(ReminderPolicy::class),
        ], $container->getDefinition(AbandonedCarts::class)->getArguments());
        self::assertTrue($container->getDefinition(AbandonedCarts::class)->isPublic());
        self::assertEquals([new Reference(AbandonedCarts::class)], $container->getDefinition(OrderEndListener::class)->getArguments());
        self::assertSame([['event' => OrderPurchased::class], ['event' => OrderCancelled::class]], $container->getDefinition(OrderEndListener::class)->getTag('kernel.event_listener'));
        self::assertEquals([new Reference(AbandonedCarts::class), new Reference(ClockInterface::class)], $container->getDefinition(SweepCommand::class)->getArguments());
        self::assertEquals([new Reference(AbandonedCarts::class), new Reference(ClockInterface::class)], $container->getDefinition(PurgeCommand::class)->getArguments());
        self::assertSame([['command' => 'phil:abandoned-cart:sweep', 'description' => 'Reminds once of each cart left untouched past the delay']], $container->getDefinition(SweepCommand::class)->getTag('console.command'));
        self::assertSame([['command' => 'phil:abandoned-cart:purge', 'description' => 'Deletes the watched carts and the consent histories no longer needed']], $container->getDefinition(PurgeCommand::class)->getTag('console.command'));
    }

    public function testTheMemoryStoreAnotherConnectionAndAnotherPolicy(): void
    {
        $container = $this->load([self::SENDER + ['store' => 'memory', 'delay_minutes' => 60, 'window_days' => 3, 'reopen_hours' => 12, 'retention_days' => 120, 'consent_proof_years' => 6, 'lock_factory' => 'app.locks']]);

        self::assertSame(InMemoryWatchedCarts::class, (string) $container->getAlias(WatchedCarts::class));
        self::assertSame(InMemoryConsentLedger::class, (string) $container->getAlias(ConsentLedger::class));
        self::assertTrue($container->getAlias(WatchedCarts::class)->isPublic());
        self::assertTrue($container->getAlias(ConsentLedger::class)->isPublic());
        self::assertSame([['method' => 'reset']], $container->getDefinition(InMemoryWatchedCarts::class)->getTag('kernel.reset'));
        self::assertSame([['method' => 'reset']], $container->getDefinition(InMemoryConsentLedger::class)->getTag('kernel.reset'));
        self::assertFalse($container->hasDefinition(DbalWatchedCarts::class));
        self::assertFalse($container->hasDefinition(AbandonedCartSchemaListener::class));
        self::assertSame([60, 3, 12, 120, 6], $container->getDefinition(ReminderPolicy::class)->getArguments());
        self::assertEquals(new Reference('app.locks'), $container->getDefinition(AbandonedCarts::class)->getArgument(5));

        $shop = $this->load([self::SENDER + ['store' => 'doctrine', 'connection' => 'shop']]);

        self::assertEquals([new Reference('doctrine.dbal.shop_connection')], $shop->getDefinition(DbalWatchedCarts::class)->getArguments());
        self::assertSame([['event' => 'postGenerateSchema', 'connection' => 'shop']], $shop->getDefinition(AbandonedCartSchemaListener::class)->getTag('doctrine.event_listener'));
    }

    public function testThePrivacyModuleIsOnByDefault(): void
    {
        $container = $this->load([self::SENDER]);

        self::assertSame(SubjectIsAddress::class, (string) $container->getAlias(SubjectAddresses::class));
        self::assertTrue($container->hasDefinition(SubjectIsAddress::class));
        self::assertEquals([new Reference(SubjectAddresses::class), new Reference(WatchedCarts::class), new Reference(ConsentLedger::class), new Reference(ClockInterface::class)], $container->getDefinition(AbandonedCartPrivacy::class)->getArguments());
        self::assertSame([[]], $container->getDefinition(AbandonedCartPrivacy::class)->getTag('phil_privacy.exporter'));
        self::assertSame([[]], $container->getDefinition(AbandonedCartPrivacy::class)->getTag('phil_privacy.eraser'));

        $off = $this->load([self::SENDER + ['privacy' => false]]);

        self::assertFalse($off->hasDefinition(AbandonedCartPrivacy::class));
        self::assertFalse($off->hasAlias(SubjectAddresses::class));
    }

    public function testTheApplicationSendsTheRemindersUnlessTheNotificationsAreOn(): void
    {
        self::assertFalse($this->load([self::SENDER])->hasAlias(ReminderSender::class));

        $container = $this->load([self::SENDER + ['notifications' => ['reopen_route' => 'shop_cart_reopen', 'unsubscribe_route' => 'shop_cart_unsubscribe']]]);

        self::assertSame(NotificationsReminderSender::class, (string) $container->getAlias(ReminderSender::class));
        self::assertEquals([
            new Reference(MailerChannelSender::class),
            new Reference(TranslatorInterface::class),
            new Reference(UrlGeneratorInterface::class),
            new Reference(ClockInterface::class),
            'shop_cart_reopen',
            'shop_cart_unsubscribe',
            'email',
            null,
        ], $container->getDefinition(NotificationsReminderSender::class)->getArguments());

        $chosen = $this->load([self::SENDER + ['notifications' => ['reopen_route' => 'a', 'unsubscribe_route' => 'b', 'channel' => 'email/marketing-2', 'locale' => 'fr']]]);

        self::assertSame(['email/marketing-2', 'fr'], \array_slice($chosen->getDefinition(NotificationsReminderSender::class)->getArguments(), 6));
        self::assertFalse($this->load([self::SENDER + ['notifications' => ['enabled' => false]]])->hasDefinition(NotificationsReminderSender::class));
    }

    /**
     * @param array<string, mixed> $notifications
     */
    #[TestWith([['reopen_route' => 'shop_cart_reopen'], 'The reminder carries its two links: give "notifications.reopen_route" and "notifications.unsubscribe_route".'])]
    #[TestWith([['unsubscribe_route' => 'shop_cart_unsubscribe'], 'The reminder carries its two links'])]
    #[TestWith([['reopen_route' => 'a', 'unsubscribe_route' => 'b', 'channel' => 'sms'], 'The channel of the reminders is "email" or "email/<transport>".'])]
    #[TestWith([['reopen_route' => 'a', 'unsubscribe_route' => 'b', 'channel' => 'email/'], 'The channel of the reminders is'])]
    #[TestWith([['reopen_route' => 'a', 'unsubscribe_route' => 'b', 'channel' => "email\n"], 'The channel of the reminders is'])]
    #[TestWith([['reopen_route' => 'a', 'unsubscribe_route' => 'b', 'channel' => 'my-email'], 'The channel of the reminders is'])]
    #[TestWith([['reopen_route' => 'a', 'unsubscribe_route' => 'b', 'channel' => 'email/Big'], 'The channel of the reminders is'])]
    #[TestWith([['reopen_route' => 'a', 'unsubscribe_route' => 'b', 'channel' => 7], 'The channel of the reminders is'])]
    public function testTheNotificationsNeedTheirRoutesAndAnEmailChannel(array $notifications, string $message): void
    {
        $this->expectException(InvalidConfigurationException::class);
        $this->expectExceptionMessageIsOrContains($message);

        $this->load([self::SENDER + ['notifications' => $notifications]]);
    }

    public function testDisabledItRegistersNothingAndNeedsNoSender(): void
    {
        $container = $this->load([['enabled' => false]]);

        self::assertFalse($container->getParameter('phil_abandoned_cart.enabled'));
        self::assertFalse($container->hasDefinition(AbandonedCarts::class));
    }

    public function testASenderIsRequiredOnceEnabled(): void
    {
        $this->expectException(InvalidConfigurationException::class);
        $this->expectExceptionMessageIsOrContains('A reminder names its sender (CASL): give "sender.name", "sender.mailing_address" and "sender.contact".');

        $this->load([['sender' => ['name' => 'Dice Shop', 'mailing_address' => '1 Main Street']]]);
    }

    public function testTheSweepNeedsALockFactory(): void
    {
        $this->expectException(InvalidConfigurationException::class);
        $this->expectExceptionMessageIsOrContains('phil_abandoned_cart.lock_factory');

        $this->load([self::SENDER + ['lock_factory' => '']]);
    }

    public function testTheAlias(): void
    {
        self::assertSame('phil_abandoned_cart', $this->extension()->getAlias());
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
        $extension = new PhilAbandonedCartBundle()->getContainerExtension();
        self::assertInstanceOf(ExtensionInterface::class, $extension);

        return $extension;
    }
}
