<?php

declare(strict_types=1);

namespace Phil\ShareLinksBundle\Tests\Unit;

use DateInterval;
use Phil\ShareLinks\Contract\DailySalts;
use Phil\ShareLinks\Contract\Hierarchy;
use Phil\ShareLinks\Contract\ShareLinkStore;
use Phil\ShareLinks\Contract\SharingPolicy;
use Phil\ShareLinks\Contract\ThresholdListener;
use Phil\ShareLinks\Contract\VisitStore;
use Phil\ShareLinks\InMemoryDailySalts;
use Phil\ShareLinks\InMemoryShareLinkStore;
use Phil\ShareLinks\InMemoryVisitStore;
use Phil\ShareLinks\NoHierarchy;
use Phil\ShareLinks\ShareLinks;
use Phil\ShareLinks\SharingAllowed;
use Phil\ShareLinks\TokenHasher;
use Phil\ShareLinksBundle\Application\Port\SharedPages;
use Phil\ShareLinksBundle\Application\Port\SubscriptionStore;
use Phil\ShareLinksBundle\Infrastructure\Doctrine\DbalDailySalts;
use Phil\ShareLinksBundle\Infrastructure\Doctrine\DbalShareLinkStore;
use Phil\ShareLinksBundle\Infrastructure\Doctrine\DbalSubscriptionStore;
use Phil\ShareLinksBundle\Infrastructure\Doctrine\DbalVisitStore;
use Phil\ShareLinksBundle\Infrastructure\Doctrine\ShareLinksSchemaListener;
use Phil\ShareLinksBundle\Infrastructure\EventDispatcher\DispatchingThresholdListener;
use Phil\ShareLinksBundle\Infrastructure\Http\ManageController;
use Phil\ShareLinksBundle\Infrastructure\Http\Pages;
use Phil\ShareLinksBundle\Infrastructure\Http\PasswordCookie;
use Phil\ShareLinksBundle\Infrastructure\Http\ShareController;
use Phil\ShareLinksBundle\Infrastructure\Http\SharedPageHeaders;
use Phil\ShareLinksBundle\Infrastructure\Http\SubscriptionController;
use Phil\ShareLinksBundle\Infrastructure\Subscription\InMemorySubscriptionStore;
use Phil\ShareLinksBundle\Infrastructure\Subscription\LinkOrigin;
use Phil\ShareLinksBundle\Infrastructure\Subscription\SubscriptionMailer;
use Phil\ShareLinksBundle\Infrastructure\Subscription\Subscriptions;
use Phil\ShareLinksBundle\Infrastructure\Subscription\SubscriptionSeal;
use Phil\ShareLinksBundle\PhilShareLinksBundle;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use Symfony\Bundle\FrameworkBundle\DependencyInjection\FrameworkExtension;
use Symfony\Component\Config\Definition\Exception\InvalidConfigurationException;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Definition;
use Symfony\Component\DependencyInjection\Extension\ExtensionInterface;
use Symfony\Component\DependencyInjection\Extension\PrependExtensionInterface;
use Symfony\Component\DependencyInjection\Reference;

#[CoversClass(PhilShareLinksBundle::class)]
final class PhilShareLinksBundleTest extends TestCase
{
    public function testTheDoctrineStoresAndTheServiceOfTheLinks(): void
    {
        $container = $this->load([]);

        self::assertTrue($container->getParameter('phil_share_links.enabled'));
        foreach ([ShareLinkStore::class => DbalShareLinkStore::class, VisitStore::class => DbalVisitStore::class, DailySalts::class => DbalDailySalts::class] as $contract => $store) {
            self::assertSame($store, (string) $container->getAlias($contract));
            self::assertEquals([new Reference('doctrine.dbal.default_connection')], $container->getDefinition($store)->getArguments());
        }

        self::assertTrue($container->getAlias(ShareLinkStore::class)->isPublic());
        self::assertTrue($container->getAlias(VisitStore::class)->isPublic());
        self::assertSame([['event' => 'postGenerateSchema', 'connection' => 'default']], $container->getDefinition(ShareLinksSchemaListener::class)->getTag('doctrine.event_listener'));
        self::assertEquals([new Reference('doctrine.dbal.default_connection')], $container->getDefinition(ShareLinksSchemaListener::class)->getArguments());
        self::assertTrue($this->load([['store' => 'doctrine']])->hasDefinition(DbalShareLinkStore::class));
        self::assertSame(NoHierarchy::class, (string) $container->getAlias(Hierarchy::class));
        self::assertSame(SharingAllowed::class, (string) $container->getAlias(SharingPolicy::class));
        self::assertTrue($container->hasDefinition(NoHierarchy::class));
        self::assertTrue($container->hasDefinition(SharingAllowed::class));
        self::assertSame(['%kernel.secret%'], $container->getDefinition(TokenHasher::class)->getArguments());
        self::assertSame(DispatchingThresholdListener::class, (string) $container->getAlias(ThresholdListener::class));
        self::assertEquals([new Reference('event_dispatcher')], $container->getDefinition(DispatchingThresholdListener::class)->getArguments());

        $links = $container->getDefinition(ShareLinks::class);
        self::assertTrue($links->isPublic());
        $arguments = $links->getArguments();
        self::assertEquals([
            new Reference(ShareLinkStore::class),
            new Reference(VisitStore::class),
            new Reference(DailySalts::class),
            new Reference(TokenHasher::class),
            new Reference(Hierarchy::class),
            new Reference(SharingPolicy::class),
            new Reference(ThresholdListener::class),
        ], \array_slice($arguments, 0, 7));
        self::assertInstanceOf(Definition::class, $arguments[7]);
        self::assertSame(DateInterval::class, $arguments[7]->getClass());
        self::assertSame(['P30D'], $arguments[7]->getArguments());

        self::assertFalse($container->hasDefinition(Pages::class));
        self::assertFalse($container->hasDefinition(ShareController::class));
        self::assertFalse($container->hasDefinition(ManageController::class));
    }

    public function testAnotherConnectionLifetimeSecretHierarchyAndPolicy(): void
    {
        $container = $this->load([['connection' => 'links', 'lifetime' => 7, 'secret' => '%env(SHARE_SECRET)%', 'hierarchy' => 'app.tree', 'policy' => 'app.policy']]);

        self::assertEquals([new Reference('doctrine.dbal.links_connection')], $container->getDefinition(DbalShareLinkStore::class)->getArguments());
        self::assertSame([['event' => 'postGenerateSchema', 'connection' => 'links']], $container->getDefinition(ShareLinksSchemaListener::class)->getTag('doctrine.event_listener'));
        self::assertSame(['P7D'], $this->lifetime($container)->getArguments());
        self::assertSame(['%env(SHARE_SECRET)%'], $container->getDefinition(TokenHasher::class)->getArguments());
        self::assertSame('app.tree', (string) $container->getAlias(Hierarchy::class));
        self::assertSame('app.policy', (string) $container->getAlias(SharingPolicy::class));
        self::assertFalse($container->hasDefinition(NoHierarchy::class));
        self::assertFalse($container->hasDefinition(SharingAllowed::class));
    }

    public function testTheMemoryStores(): void
    {
        $container = $this->load([['store' => 'memory']]);

        self::assertSame(InMemoryShareLinkStore::class, (string) $container->getAlias(ShareLinkStore::class));
        self::assertTrue($container->getAlias(ShareLinkStore::class)->isPublic());
        self::assertSame(InMemoryVisitStore::class, (string) $container->getAlias(VisitStore::class));
        self::assertTrue($container->getAlias(VisitStore::class)->isPublic());
        self::assertSame(InMemoryDailySalts::class, (string) $container->getAlias(DailySalts::class));
        self::assertTrue($container->hasDefinition(InMemoryShareLinkStore::class));
        self::assertTrue($container->hasDefinition(InMemoryVisitStore::class));
        self::assertTrue($container->hasDefinition(InMemoryDailySalts::class));
        self::assertFalse($container->hasDefinition(DbalShareLinkStore::class));
        self::assertFalse($container->hasDefinition(ShareLinksSchemaListener::class));
    }

    public function testThePagesALinkOpens(): void
    {
        $container = $this->load([['layout' => 'shared.html.twig', 'pages' => ['renderer' => 'app.pages']]]);

        self::assertSame('app.pages', (string) $container->getAlias(SharedPages::class));
        self::assertEquals([new Reference('twig'), 'shared.html.twig'], $container->getDefinition(Pages::class)->getArguments());
        self::assertSame([['event' => 'kernel.response', 'method' => 'onResponse']], $container->getDefinition(SharedPageHeaders::class)->getTag('kernel.event_listener'));
        self::assertSame(['%kernel.secret%'], $container->getDefinition(PasswordCookie::class)->getArguments());

        $controller = $container->getDefinition(ShareController::class);
        self::assertTrue($controller->isPublic());
        self::assertTrue($controller->hasTag('controller.service_arguments'));
        self::assertEquals([
            new Reference(ShareLinks::class),
            new Reference(ShareLinkStore::class),
            new Reference(TokenHasher::class),
            new Reference(SharedPages::class),
            new Reference(Pages::class),
            new Reference(PasswordCookie::class),
            new Reference('limiter.phil_share_links_password'),
            new Reference('router'),
            new Reference('clock'),
            new Reference('security.csrf.token_manager'),
        ], $controller->getArguments());
        self::assertFalse($container->hasDefinition(ManageController::class));
    }

    public function testAnotherPasswordLimiter(): void
    {
        $container = $this->load([['pages' => ['renderer' => 'app.pages', 'password_limiter' => 'limiter.strict']]]);

        self::assertEquals(new Reference('limiter.strict'), $container->getDefinition(ShareController::class)->getArgument(6));
    }

    public function testThePagesNeedTheirRenderer(): void
    {
        $this->expectException(InvalidConfigurationException::class);
        $this->expectExceptionMessageIsOrContains('phil_share_links.pages.renderer names the service that shows a shared resource');

        $this->load([['pages' => true]]);
    }

    public function testTheManagementPage(): void
    {
        $container = $this->load([['management' => true]]);

        self::assertEquals([new Reference('twig'), '@PhilShareLinks/layout.html.twig'], $container->getDefinition(Pages::class)->getArguments());
        self::assertTrue($container->hasDefinition(SharedPageHeaders::class));
        self::assertFalse($container->hasDefinition(ShareController::class));

        $controller = $container->getDefinition(ManageController::class);
        self::assertTrue($controller->isPublic());
        self::assertTrue($controller->hasTag('controller.service_arguments'));
        self::assertEquals([
            new Reference(ShareLinks::class),
            new Reference('security.authorization_checker'),
            new Reference('security.token_storage'),
            new Reference('security.csrf.token_manager'),
            new Reference(Pages::class),
            new Reference('router'),
            new Reference('clock'),
        ], $controller->getArguments());
    }

    public function testTheSubscriptionsOfTheReaders(): void
    {
        $container = $this->load([['pages' => ['renderer' => 'app.pages'], 'subscriptions' => ['sender' => 'pages@example.com']]]);

        self::assertSame(DbalSubscriptionStore::class, (string) $container->getAlias(SubscriptionStore::class));
        self::assertTrue($container->getAlias(SubscriptionStore::class)->isPublic());
        self::assertEquals([new Reference('doctrine.dbal.default_connection')], $container->getDefinition(DbalSubscriptionStore::class)->getArguments());
        self::assertSame(['%kernel.secret%'], $container->getDefinition(SubscriptionSeal::class)->getArguments());
        self::assertEquals([new Reference('mailer'), new Reference('twig'), new Reference('router'), 'pages@example.com', new Reference(LinkOrigin::class)], $container->getDefinition(SubscriptionMailer::class)->getArguments());
        self::assertSame(['%'.LinkOrigin::PARAMETER.'%', '%kernel.debug%'], $container->getDefinition(LinkOrigin::class)->getArguments());
        self::assertNull($container->getParameter(LinkOrigin::PARAMETER));

        $subscriptions = $container->getDefinition(Subscriptions::class);
        self::assertTrue($subscriptions->isPublic());
        self::assertEquals([
            new Reference(SubscriptionStore::class),
            new Reference(ShareLinkStore::class),
            new Reference(TokenHasher::class),
            new Reference(Hierarchy::class),
            new Reference(SharingPolicy::class),
            new Reference(SubscriptionSeal::class),
            new Reference(SubscriptionMailer::class),
            new Reference('clock'),
        ], $subscriptions->getArguments());

        $controller = $container->getDefinition(SubscriptionController::class);
        self::assertTrue($controller->isPublic());
        self::assertTrue($controller->hasTag('controller.service_arguments'));
        self::assertEquals([
            new Reference(Subscriptions::class),
            new Reference(ShareLinks::class),
            new Reference(ShareLinkStore::class),
            new Reference(TokenHasher::class),
            new Reference(Pages::class),
            new Reference(PasswordCookie::class),
            new Reference('limiter.phil_share_links_subscription'),
            new Reference('router'),
            new Reference('clock'),
            new Reference('security.csrf.token_manager'),
        ], $controller->getArguments());
    }

    public function testTheSubscriptionsInMemoryAndAnotherLimiter(): void
    {
        $container = $this->load([['store' => 'memory', 'secret' => '%env(SHARE_SECRET)%', 'pages' => ['renderer' => 'app.pages'], 'subscriptions' => ['sender' => 'pages@example.com', 'limiter' => 'limiter.strict']]]);

        self::assertSame(InMemorySubscriptionStore::class, (string) $container->getAlias(SubscriptionStore::class));
        self::assertTrue($container->getAlias(SubscriptionStore::class)->isPublic());
        self::assertTrue($container->hasDefinition(InMemorySubscriptionStore::class));
        self::assertFalse($container->hasDefinition(DbalSubscriptionStore::class));
        self::assertSame(['%env(SHARE_SECRET)%'], $container->getDefinition(SubscriptionSeal::class)->getArguments());
        self::assertEquals(new Reference('limiter.strict'), $container->getDefinition(SubscriptionController::class)->getArgument(6));
    }

    public function testNoSubscriptionWithoutBeingAsked(): void
    {
        $container = $this->load([['pages' => ['renderer' => 'app.pages']]]);

        self::assertFalse($container->hasDefinition(Subscriptions::class));
        self::assertFalse($container->hasDefinition(SubscriptionController::class));
        self::assertTrue($container->hasAlias(SubscriptionStore::class));
    }

    public function testTheSubscriptionsNeedThePages(): void
    {
        $this->expectException(InvalidConfigurationException::class);
        $this->expectExceptionMessageIsOrContains('phil_share_links.subscriptions needs phil_share_links.pages');

        $this->load([['subscriptions' => ['sender' => 'pages@example.com']]]);
    }

    #[TestWith([null])]
    #[TestWith([''])]
    public function testTheSubscriptionsNeedTheirSender(?string $sender): void
    {
        $this->expectException(InvalidConfigurationException::class);
        $this->expectExceptionMessageIsOrContains('phil_share_links.subscriptions.sender names the address');

        $this->load([['pages' => ['renderer' => 'app.pages'], 'subscriptions' => ['sender' => $sender]]]);
    }

    #[TestWith([0])]
    #[TestWith([3651])]
    public function testTheLifetimeIsBounded(int $lifetime): void
    {
        $this->expectException(InvalidConfigurationException::class);

        $this->load([['lifetime' => $lifetime]]);
    }

    public function testTheLifetimeBoundsAreAccepted(): void
    {
        self::assertSame(['P1D'], $this->lifetime($this->load([['lifetime' => 1]]))->getArguments());
        self::assertSame(['P3650D'], $this->lifetime($this->load([['lifetime' => 3650]]))->getArguments());
    }

    public function testThePasswordLimiterIsDefinedInFrameworkBundle(): void
    {
        $builder = new ContainerBuilder();
        $builder->registerExtension(new FrameworkExtension());

        $extension = new PhilShareLinksBundle()->getContainerExtension();
        self::assertInstanceOf(PrependExtensionInterface::class, $extension);

        $extension->prepend($builder);

        self::assertSame([['rate_limiter' => [
            'phil_share_links_password' => ['policy' => 'sliding_window', 'limit' => 5, 'interval' => '15 minutes'],
            'phil_share_links_subscription' => ['policy' => 'sliding_window', 'limit' => 5, 'interval' => '1 hour'],
        ]]], $builder->getExtensionConfig('framework'));

        $alone = new ContainerBuilder();
        $extension->prepend($alone);
        self::assertSame([], $alone->getExtensionConfig('framework'));
    }

    public function testTheConfigurationCanBeDisabled(): void
    {
        $container = $this->load([['enabled' => false, 'pages' => true]]);

        self::assertFalse($container->getParameter('phil_share_links.enabled'));
        self::assertFalse($container->hasDefinition(ShareLinks::class));
    }

    public function testTheAlias(): void
    {
        self::assertSame('phil_share_links', $this->extension()->getAlias());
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

    private function lifetime(ContainerBuilder $container): Definition
    {
        $lifetime = $container->getDefinition(ShareLinks::class)->getArgument(7);
        self::assertInstanceOf(Definition::class, $lifetime);

        return $lifetime;
    }

    private function extension(): ExtensionInterface
    {
        $extension = new PhilShareLinksBundle()->getContainerExtension();
        self::assertInstanceOf(ExtensionInterface::class, $extension);

        return $extension;
    }
}
