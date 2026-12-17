<?php

declare(strict_types=1);

namespace Phil\DigitalDownloadsBundle\Tests\Unit;

use Phil\CommerceBundle\Domain\Contract\RefundRepository;
use Phil\CommerceBundle\Domain\Event\OrderCancelled;
use Phil\CommerceBundle\Domain\Event\OrderPurchased;
use Phil\CommerceBundle\Domain\Event\OrderRefunded;
use Phil\CommerceBundle\Domain\Repository\OrderRepository;
use Phil\CommerceBundle\Domain\Repository\PaymentRepository;
use Phil\DigitalDownloads\Contract\Catalog;
use Phil\DigitalDownloads\Contract\ClaimStore;
use Phil\DigitalDownloads\Contract\EntitlementStore;
use Phil\DigitalDownloads\Contract\FileReader;
use Phil\DigitalDownloads\Doctrine\DbalClaimStore;
use Phil\DigitalDownloads\Doctrine\DbalEntitlementStore;
use Phil\DigitalDownloads\Doctrine\KeyMigration;
use Phil\DigitalDownloads\Downloads;
use Phil\DigitalDownloads\FileContents;
use Phil\DigitalDownloads\Giveaways;
use Phil\DigitalDownloads\Memory\InMemoryClaimStore;
use Phil\DigitalDownloads\Memory\InMemoryEntitlementStore;
use Phil\DigitalDownloadsBundle\Application\Port\Recipients;
use Phil\DigitalDownloadsBundle\Infrastructure\Commerce\CommercePurchases;
use Phil\DigitalDownloadsBundle\Infrastructure\Console\MigrateKeysCommand;
use Phil\DigitalDownloadsBundle\Infrastructure\Console\PurgeCommand;
use Phil\DigitalDownloadsBundle\Infrastructure\Doctrine\DownloadsSchemaListener;
use Phil\DigitalDownloadsBundle\Infrastructure\Http\DownloadsGuard;
use Phil\DigitalDownloadsBundle\Infrastructure\Http\FileController;
use Phil\DigitalDownloadsBundle\Infrastructure\Http\GiveawayController;
use Phil\DigitalDownloadsBundle\Infrastructure\Http\PageController;
use Phil\DigitalDownloadsBundle\Infrastructure\Http\Pages;
use Phil\DigitalDownloadsBundle\Infrastructure\Mailer\DownloadMail;
use Phil\DigitalDownloadsBundle\Infrastructure\Mailer\DownloadPages;
use Phil\DigitalDownloadsBundle\Infrastructure\Storage\DirectoryFiles;
use Phil\DigitalDownloadsBundle\PhilDigitalDownloadsBundle;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use Symfony\Bundle\FrameworkBundle\DependencyInjection\FrameworkExtension;
use Symfony\Component\Config\Definition\Exception\InvalidConfigurationException;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\DependencyInjection\Extension\ExtensionInterface;
use Symfony\Component\DependencyInjection\Extension\PrependExtensionInterface;
use Symfony\Component\DependencyInjection\Reference;

#[CoversClass(PhilDigitalDownloadsBundle::class)]
final class PhilDigitalDownloadsBundleTest extends TestCase
{
    private const array CATALOG = ['catalog' => 'app.catalog'];

    public function testTheDoctrineStoreAndTheServiceOfTheDownloads(): void
    {
        $container = $this->load([self::CATALOG]);

        self::assertTrue($container->getParameter('phil_digital_downloads.enabled'));
        self::assertSame(DbalEntitlementStore::class, (string) $container->getAlias(EntitlementStore::class));
        self::assertTrue($container->getAlias(EntitlementStore::class)->isPublic());
        self::assertEquals([new Reference('doctrine.dbal.default_connection')], $container->getDefinition(DbalEntitlementStore::class)->getArguments());
        self::assertEquals([new Reference('doctrine.dbal.default_connection')], $container->getDefinition(DownloadsSchemaListener::class)->getArguments());
        self::assertSame([['event' => 'postGenerateSchema', 'connection' => 'default']], $container->getDefinition(DownloadsSchemaListener::class)->getTag('doctrine.event_listener'));
        self::assertSame('app.catalog', (string) $container->getAlias(Catalog::class));
        self::assertEquals([new Reference(EntitlementStore::class), new Reference(Catalog::class), new Reference('uri_signer'), new Reference('clock'), 900], $container->getDefinition(Downloads::class)->getArguments());
        self::assertTrue($container->getDefinition(Downloads::class)->isPublic());
        self::assertFalse($container->hasDefinition(CommercePurchases::class));
        self::assertSame(DbalClaimStore::class, (string) $container->getAlias(ClaimStore::class));
        self::assertTrue($container->getAlias(ClaimStore::class)->isPublic());
        self::assertEquals([new Reference('doctrine.dbal.default_connection')], $container->getDefinition(DbalClaimStore::class)->getArguments());
        self::assertEquals([new Reference(Downloads::class), new Reference(Catalog::class), new Reference(ClaimStore::class), new Reference('clock'), 86_400], $container->getDefinition(Giveaways::class)->getArguments());
        self::assertTrue($container->getDefinition(Giveaways::class)->isPublic());
        self::assertEquals([new Reference(Giveaways::class)], $container->getDefinition(PurgeCommand::class)->getArguments());
        self::assertSame([['command' => 'phil:digital-downloads:purge', 'description' => 'Removes the requests for free products never confirmed whose link has expired']], $container->getDefinition(PurgeCommand::class)->getTag('console.command'));
        self::assertFalse($container->hasDefinition(PageController::class));
    }

    public function testThePagesReadTheirFilesFromADirectory(): void
    {
        $container = $this->load([self::CATALOG + ['confirmation_lifetime' => 600, 'pages' => ['from' => 'shop@example.org', 'directory' => '/srv/downloads']]]);

        self::assertSame(600, $container->getDefinition(Giveaways::class)->getArgument(4));
        self::assertSame(['/srv/downloads'], $container->getDefinition(DirectoryFiles::class)->getArguments());
        self::assertSame(DirectoryFiles::class, (string) $container->getAlias(FileReader::class));
        self::assertEquals([new Reference(FileReader::class)], $container->getDefinition(FileContents::class)->getArguments());
        self::assertEquals([new Reference('security.csrf.token_manager')], $container->getDefinition(DownloadsGuard::class)->getArguments());
        self::assertEquals([new Reference('twig'), new Reference('router'), new Reference(DownloadsGuard::class), '@PhilDigitalDownloads/layout.html.twig'], $container->getDefinition(Pages::class)->getArguments());
        self::assertEquals([new Reference('mailer.transports'), new Reference('twig'), new Reference('translator'), 'shop@example.org'], $container->getDefinition(DownloadMail::class)->getArguments());
        self::assertEquals([new Reference(Downloads::class), new Reference('router'), new Reference(DownloadMail::class)], $container->getDefinition(DownloadPages::class)->getArguments());
        self::assertEquals([new Reference(Downloads::class), new Reference(EntitlementStore::class), new Reference(DownloadPages::class), new Reference(Pages::class), new Reference(DownloadsGuard::class)], $container->getDefinition(PageController::class)->getArguments());
        self::assertEquals([new Reference(Downloads::class), new Reference(FileContents::class), new Reference(Pages::class), new Reference(DirectoryFiles::class), null], $container->getDefinition(FileController::class)->getArguments());
        self::assertEquals([new Reference(Giveaways::class), new Reference(DownloadMail::class), new Reference(DownloadPages::class), new Reference(Pages::class), new Reference(DownloadsGuard::class)], $container->getDefinition(GiveawayController::class)->getArguments());

        foreach ([PageController::class, FileController::class, GiveawayController::class] as $controller) {
            self::assertTrue($container->getDefinition($controller)->isPublic());
            self::assertTrue($container->getDefinition($controller)->hasTag('controller.service_arguments'));
        }
    }

    public function testThePagesReadTheirFilesFromAServiceAndCacheTheStamps(): void
    {
        $container = $this->load([self::CATALOG + ['pages' => ['from' => 'shop@example.org', 'reader' => 'app.files', 'stamp_cache' => 'cache.stamps', 'layout' => 'shop/layout.html.twig']]]);

        self::assertFalse($container->hasDefinition(DirectoryFiles::class));
        self::assertSame('app.files', (string) $container->getAlias(FileReader::class));
        self::assertEquals([new Reference(Downloads::class), new Reference(FileContents::class), new Reference(Pages::class), null, new Reference('cache.stamps')], $container->getDefinition(FileController::class)->getArguments());
        self::assertSame('shop/layout.html.twig', $container->getDefinition(Pages::class)->getArgument(3));
    }

    public function testThePagesNeedTheAddressOfTheirEmails(): void
    {
        $this->expectException(InvalidConfigurationException::class);
        $this->expectExceptionMessageIsOrContains('phil_digital_downloads.pages.from names the address the emails of the downloads are sent from.');

        $this->load([self::CATALOG + ['pages' => ['directory' => '/srv/downloads']]]);
    }

    /**
     * @param array<string, string> $files
     */
    #[TestWith([[]])]
    #[TestWith([['directory' => '/srv/downloads', 'reader' => 'app.files']])]
    public function testThePagesReadTheirFilesFromOnePlace(array $files): void
    {
        $this->expectException(InvalidConfigurationException::class);
        $this->expectExceptionMessageIsOrContains('phil_digital_downloads.pages names where the files are read');

        $this->load([self::CATALOG + ['pages' => ['from' => 'shop@example.org'] + $files]]);
    }

    public function testTheBridgeSendsThePageWhenThePagesAreOn(): void
    {
        $container = $this->load([self::CATALOG + ['pages' => ['from' => 'shop@example.org', 'directory' => '/srv'], 'commerce' => ['recipients' => 'app.recipients']]]);

        self::assertEquals(new Reference(DownloadPages::class), $container->getDefinition(CommercePurchases::class)->getArgument(7));
    }

    #[TestWith([599])]
    #[TestWith([604_801])]
    public function testTheLifetimeOfAConfirmationIsBounded(int $lifetime): void
    {
        $this->expectException(InvalidConfigurationException::class);

        $this->load([self::CATALOG + ['confirmation_lifetime' => $lifetime]]);
    }

    public function testTheTokenOfTheFormsIsStateless(): void
    {
        $builder = new ContainerBuilder();
        $builder->registerExtension(new FrameworkExtension());

        $bundle = new PhilDigitalDownloadsBundle();
        $extension = $bundle->getContainerExtension();
        self::assertInstanceOf(PrependExtensionInterface::class, $extension);

        $extension->prepend($builder);

        self::assertSame([['csrf_protection' => ['stateless_token_ids' => ['phil_digital_downloads']]]], $builder->getExtensionConfig('framework'));

        $alone = new ContainerBuilder();
        $extension->prepend($alone);
        self::assertSame([], $alone->getExtensionConfig('framework'));
    }

    public function testAnotherConnectionAndLifetime(): void
    {
        $container = $this->load([self::CATALOG + ['store' => 'doctrine', 'connection' => 'shop', 'link_lifetime' => 60]]);

        self::assertEquals([new Reference('doctrine.dbal.shop_connection')], $container->getDefinition(DbalEntitlementStore::class)->getArguments());
        self::assertEquals([new Reference('doctrine.dbal.shop_connection')], $container->getDefinition(DbalClaimStore::class)->getArguments());
        self::assertSame([['event' => 'postGenerateSchema', 'connection' => 'shop']], $container->getDefinition(DownloadsSchemaListener::class)->getTag('doctrine.event_listener'));
        self::assertSame(60, $container->getDefinition(Downloads::class)->getArgument(4));
    }

    public function testTheMemoryStore(): void
    {
        $container = $this->load([self::CATALOG + ['store' => 'memory']]);

        self::assertSame(InMemoryEntitlementStore::class, (string) $container->getAlias(EntitlementStore::class));
        self::assertTrue($container->getAlias(EntitlementStore::class)->isPublic());
        self::assertSame([['method' => 'reset']], $container->getDefinition(InMemoryEntitlementStore::class)->getTag('kernel.reset'));
        self::assertFalse($container->hasDefinition(DbalEntitlementStore::class));
        self::assertSame(InMemoryClaimStore::class, (string) $container->getAlias(ClaimStore::class));
        self::assertTrue($container->getAlias(ClaimStore::class)->isPublic());
        self::assertSame([['method' => 'reset']], $container->getDefinition(InMemoryClaimStore::class)->getTag('kernel.reset'));
        self::assertFalse($container->hasDefinition(DbalClaimStore::class));
        self::assertFalse($container->hasDefinition(DownloadsSchemaListener::class));
    }

    public function testTheBridgeWithTheCommerce(): void
    {
        $container = $this->load([self::CATALOG + ['commerce' => ['recipients' => 'app.recipients', 'sellable_types' => ['download', 'download', 'ebook']]]]);

        self::assertSame('app.recipients', (string) $container->getAlias(Recipients::class));
        $bridge = $container->getDefinition(CommercePurchases::class);
        self::assertEquals([
            new Reference(Downloads::class),
            new Reference(OrderRepository::class),
            new Reference(PaymentRepository::class),
            new Reference(RefundRepository::class),
            new Reference(Recipients::class),
            ['download', 'ebook'],
            new Reference('logger', ContainerInterface::NULL_ON_INVALID_REFERENCE),
            null,
        ], $bridge->getArguments());
        self::assertSame([
            ['event' => OrderPurchased::class, 'method' => 'purchased'],
            ['event' => OrderRefunded::class, 'method' => 'refunded'],
            ['event' => OrderCancelled::class, 'method' => 'cancelled'],
        ], $bridge->getTag('kernel.event_listener'));
        self::assertTrue($bridge->isPublic());
        self::assertEquals([new Reference('doctrine.dbal.default_connection')], $container->getDefinition(KeyMigration::class)->getArguments());
        $migrate = $container->getDefinition(MigrateKeysCommand::class);
        self::assertEquals([new Reference(KeyMigration::class), new Reference(OrderRepository::class), new Reference(Recipients::class)], $migrate->getArguments());
        self::assertSame([['command' => 'phil:digital-downloads:migrate-keys', 'description' => 'Moves the rights kept under an address in lowercase to the address of their order']], $migrate->getTag('console.command'));
    }

    public function testTheKeysMigrateOnlyFromADatabaseAndWithTheOrders(): void
    {
        self::assertTrue($this->load([self::CATALOG])->hasDefinition(KeyMigration::class));
        self::assertFalse($this->load([self::CATALOG])->hasDefinition(MigrateKeysCommand::class));

        $memory = $this->load([self::CATALOG + ['store' => 'memory', 'commerce' => ['recipients' => 'app.recipients']]]);
        self::assertFalse($memory->hasDefinition(KeyMigration::class));
        self::assertFalse($memory->hasDefinition(MigrateKeysCommand::class));
    }

    public function testTheDownloadsAreTheDefaultSellableType(): void
    {
        $container = $this->load([self::CATALOG + ['commerce' => ['recipients' => 'app.recipients']]]);

        self::assertSame(['download'], $container->getDefinition(CommercePurchases::class)->getArgument(5));
    }

    public function testTheBridgeNeedsItsRecipients(): void
    {
        $this->expectException(InvalidConfigurationException::class);
        $this->expectExceptionMessageIsOrContains('phil_digital_downloads.commerce.recipients names the service that gives the address of the buyer of an order');

        $this->load([self::CATALOG + ['commerce' => true]]);
    }

    public function testTheCatalogueIsRequired(): void
    {
        $this->expectException(InvalidConfigurationException::class);
        $this->expectExceptionMessageIsOrContains('phil_digital_downloads.catalog names the service of the products on sale');

        $this->load([]);
    }

    #[TestWith([59])]
    #[TestWith([86_401])]
    public function testTheLifetimeOfALinkIsBounded(int $lifetime): void
    {
        $this->expectException(InvalidConfigurationException::class);

        $this->load([self::CATALOG + ['link_lifetime' => $lifetime]]);
    }

    public function testTheConfigurationCanBeDisabled(): void
    {
        $container = $this->load([['enabled' => false]]);

        self::assertFalse($container->getParameter('phil_digital_downloads.enabled'));
        self::assertFalse($container->hasDefinition(Downloads::class));
    }

    public function testTheAlias(): void
    {
        self::assertSame('phil_digital_downloads', $this->extension()->getAlias());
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
        $extension = new PhilDigitalDownloadsBundle()->getContainerExtension();
        self::assertInstanceOf(ExtensionInterface::class, $extension);

        return $extension;
    }
}
