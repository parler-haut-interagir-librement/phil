<?php

declare(strict_types=1);

namespace Phil\CommerceStorefrontBundle\Tests\Unit;

use Phil\AccessLinks\AccessLinks;
use Phil\AccessLinks\Dbal\DbalInvitationStore;
use Phil\AccessLinks\LinkFormat;
use Phil\AccessLinks\TokenHasher;
use Phil\CommerceBundle\Application\Channels;
use Phil\CommerceBundle\Application\OrderModifier;
use Phil\CommerceBundle\Application\PaymentLinks;
use Phil\CommerceBundle\Application\PaymentMethods;
use Phil\CommerceBundle\Application\Payments;
use Phil\CommerceBundle\Domain\Repository\OrderRepository;
use Phil\CommerceBundle\PhilCommerceBundle;
use Phil\CommerceCatalogBundle\Application\Contract\ProductClassification;
use Phil\CommerceCatalogBundle\Application\Contract\ProductListing;
use Phil\CommerceCatalogBundle\Application\ProductAccess;
use Phil\CommerceCatalogBundle\Application\ProductTexts;
use Phil\CommerceCatalogBundle\Application\ProductVariants;
use Phil\CommerceCatalogBundle\Domain\Repository\ProductRepository;
use Phil\CommerceLogisticsBundle\Application\DeliveryOptions;
use Phil\CommerceLogisticsBundle\Application\OrderReservations;
use Phil\CommerceLogisticsBundle\PhilCommerceLogisticsBundle;
use Phil\CommerceStorefrontBundle\Application\Carts;
use Phil\CommerceStorefrontBundle\Application\CartSweeper;
use Phil\CommerceStorefrontBundle\Application\Catalogue;
use Phil\CommerceStorefrontBundle\Application\CheckoutFlow;
use Phil\CommerceStorefrontBundle\Application\ConfiguredTaxZones;
use Phil\CommerceStorefrontBundle\Application\Contract\ClaimLinkRequests;
use Phil\CommerceStorefrontBundle\Application\Contract\ClaimLinks;
use Phil\CommerceStorefrontBundle\Application\Contract\ClaimLinkSender;
use Phil\CommerceStorefrontBundle\Application\Contract\CustomerAccounts;
use Phil\CommerceStorefrontBundle\Application\Contract\CustomerGroups;
use Phil\CommerceStorefrontBundle\Application\Contract\CustomerOrders;
use Phil\CommerceStorefrontBundle\Application\Contract\DeliveryOptionSource;
use Phil\CommerceStorefrontBundle\Application\Contract\OrderNumbers;
use Phil\CommerceStorefrontBundle\Application\Contract\OrderStock;
use Phil\CommerceStorefrontBundle\Application\Contract\TaxZones;
use Phil\CommerceStorefrontBundle\Application\Contract\UnitOfWork;
use Phil\CommerceStorefrontBundle\Application\CustomerOrderList;
use Phil\CommerceStorefrontBundle\Application\DisplayPrices;
use Phil\CommerceStorefrontBundle\Application\GuestClaims;
use Phil\CommerceStorefrontBundle\Application\GuestDetailsRetention;
use Phil\CommerceStorefrontBundle\Application\Handler\SendClaimLinkHandler;
use Phil\CommerceStorefrontBundle\Application\ImmediateClaimLinkRequests;
use Phil\CommerceStorefrontBundle\Application\Message\SendClaimLink;
use Phil\CommerceStorefrontBundle\Application\NoCustomerGroups;
use Phil\CommerceStorefrontBundle\Application\NoDeliveryOptions;
use Phil\CommerceStorefrontBundle\Application\PaymentRetries;
use Phil\CommerceStorefrontBundle\Application\ProductDetails;
use Phil\CommerceStorefrontBundle\Application\RandomOrderNumbers;
use Phil\CommerceStorefrontBundle\Application\UserIdentifierAccounts;
use Phil\CommerceStorefrontBundle\Domain\Repository\CartRepository;
use Phil\CommerceStorefrontBundle\Domain\Repository\CheckoutRepository;
use Phil\CommerceStorefrontBundle\Infrastructure\AccessLinks\AccessLinksClaimLinks;
use Phil\CommerceStorefrontBundle\Infrastructure\Console\SweepCartsCommand;
use Phil\CommerceStorefrontBundle\Infrastructure\DependencyInjection\CsrfProtectionPass;
use Phil\CommerceStorefrontBundle\Infrastructure\DependencyInjection\StorefrontServices;
use Phil\CommerceStorefrontBundle\Infrastructure\Doctrine\BinaryKeysListener;
use Phil\CommerceStorefrontBundle\Infrastructure\Doctrine\DoctrineCartRepository;
use Phil\CommerceStorefrontBundle\Infrastructure\Doctrine\DoctrineCheckoutRepository;
use Phil\CommerceStorefrontBundle\Infrastructure\Doctrine\DoctrineCustomerOrders;
use Phil\CommerceStorefrontBundle\Infrastructure\Doctrine\DoctrineUnitOfWork;
use Phil\CommerceStorefrontBundle\Infrastructure\Http\AccountController;
use Phil\CommerceStorefrontBundle\Infrastructure\Http\CartController;
use Phil\CommerceStorefrontBundle\Infrastructure\Http\CartCookie;
use Phil\CommerceStorefrontBundle\Infrastructure\Http\CatalogueController;
use Phil\CommerceStorefrontBundle\Infrastructure\Http\CheckoutController;
use Phil\CommerceStorefrontBundle\Infrastructure\Http\ClaimController;
use Phil\CommerceStorefrontBundle\Infrastructure\Http\Pages;
use Phil\CommerceStorefrontBundle\Infrastructure\Http\PaymentRetryController;
use Phil\CommerceStorefrontBundle\Infrastructure\Http\PrivatePages;
use Phil\CommerceStorefrontBundle\Infrastructure\Http\StorefrontContext;
use Phil\CommerceStorefrontBundle\Infrastructure\Http\StorefrontGuard;
use Phil\CommerceStorefrontBundle\Infrastructure\Logistics\LogisticsDeliveryOptions;
use Phil\CommerceStorefrontBundle\Infrastructure\Logistics\LogisticsOrderStock;
use Phil\CommerceStorefrontBundle\Infrastructure\Mailer\MailerClaimLinkSender;
use Phil\CommerceStorefrontBundle\Infrastructure\Messenger\MessengerClaimLinkRequests;
use Phil\CommerceStorefrontBundle\Infrastructure\Security\OrderVoter;
use Phil\CommerceStorefrontBundle\Infrastructure\Twig\Components\CartComponent;
use Phil\CommerceStorefrontBundle\PhilCommerceStorefrontBundle;
use Phil\Url\Url;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Config\Definition\Exception\InvalidConfigurationException;
use Symfony\Component\DependencyInjection\Argument\TaggedIteratorArgument;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\DependencyInjection\Definition;
use Symfony\Component\DependencyInjection\Extension\Extension;
use Symfony\Component\DependencyInjection\Reference;

/**
 * What the storefront wires: each service with its arguments, visibility and tags, the aliases that answer the
 * contracts, the optional pieces, and the bounds of the configuration they come from.
 */
#[CoversClass(PhilCommerceStorefrontBundle::class)]
#[CoversClass(StorefrontServices::class)]
final class ServicesWiringTest extends TestCase
{
    private const string ENTITY_MANAGER = '@doctrine.orm.entity_manager';

    private const string CLAIMS_PAGE = 'https://shop.example/claim';

    public function testTheServicesOfTheDefaults(): void
    {
        $container = $this->load([]);
        $manager = self::ENTITY_MANAGER;
        $clock = '@clock';
        $guard = '@'.StorefrontGuard::class;
        $context = '@'.StorefrontContext::class;
        $pages = '@'.Pages::class;
        $carts = '@'.Carts::class;
        $cookie = '@'.CartCookie::class;
        $accounts = '@'.CustomerAccounts::class;
        $orders = '@'.OrderRepository::class;
        $checkouts = '@'.CheckoutRepository::class;
        $unit = '@'.UnitOfWork::class;
        $orderList = '@'.CustomerOrderList::class;
        $modifier = '@'.OrderModifier::class;

        $expected = [
            DoctrineUnitOfWork::class => [[$manager], false, []],
            DoctrineCartRepository::class => [[$manager], false, []],
            DoctrineCheckoutRepository::class => [[$manager], false, []],
            DoctrineCustomerOrders::class => [[$manager], false, []],
            BinaryKeysListener::class => [[], false, ['doctrine.event_listener' => [['event' => 'loadClassMetadata']]]],
            RandomOrderNumbers::class => [['W-'], false, []],
            ConfiguredTaxZones::class => [[[]], false, []],
            UserIdentifierAccounts::class => [[], false, []],
            NoCustomerGroups::class => [[], false, []],
            NoDeliveryOptions::class => [[], false, []],
            DisplayPrices::class => [['tagged:'.PhilCommerceBundle::SELLABLE_RESOLVER_TAG, 'tagged:'.PhilCommerceBundle::UNIT_PRICE_RESOLVER_TAG, 'tagged:'.PhilCommerceBundle::SMALLEST_QUANTITY_TAG], false, []],
            Catalogue::class => [['@'.ProductListing::class, '@?'.ProductClassification::class], false, []],
            ProductDetails::class => [[
                '@'.ProductRepository::class,
                '@'.ProductAccess::class,
                '@'.ProductVariants::class,
                '@'.ProductTexts::class,
                '@'.DisplayPrices::class,
                $clock,
            ], false, []],
            Carts::class => [[
                '@'.CartRepository::class,
                $orders,
                '@'.Channels::class,
                $modifier,
                '@'.OrderNumbers::class,
                '@'.ProductRepository::class,
                '@'.ProductAccess::class,
                $unit,
                $clock,
                99,
            ], true, []],
            CheckoutFlow::class => [[
                $checkouts,
                $modifier,
                '@'.Payments::class,
                '@'.DeliveryOptionSource::class,
                '@'.TaxZones::class,
                $accounts,
                $unit,
                $clock,
                [],
                '@'.PaymentMethods::class,
                '@?'.OrderStock::class,
            ], true, []],
            PaymentRetries::class => [['@'.PaymentLinks::class, '@'.Payments::class, '@'.CheckoutFlow::class, $unit, $clock], true, []],
            CustomerOrderList::class => [['@'.CustomerOrders::class, $orders, $checkouts], false, []],
            CartSweeper::class => [['@'.CartRepository::class, $orders, $unit, $clock, 30], true, []],
            GuestDetailsRetention::class => [[$checkouts, $unit, $clock, 365], true, []],
            SweepCartsCommand::class => [['@'.CartSweeper::class, '@'.GuestDetailsRetention::class], false, ['console.command' => [[]]]],
            CartCookie::class => [['phil_cart', true, 30], false, []],
            StorefrontGuard::class => [['@'.CsrfProtectionPass::TOKEN_MANAGER], false, []],
            StorefrontContext::class => [['@'.Channels::class, $accounts, '@?security.token_storage', null, '@'.CustomerGroups::class], false, []],
            Pages::class => [['@twig', '@router', $guard, '@PhilCommerceStorefront/layout.html.twig'], false, []],
            PrivatePages::class => [[], false, ['kernel.event_listener' => [['event' => 'kernel.response', 'priority' => -1100]]]],
            CatalogueController::class => [['@'.Catalogue::class, '@'.ProductDetails::class, $context, $pages, [], 24], true, ['controller.service_arguments' => [[]]]],
            CartController::class => [[$carts, $cookie, $guard, $context, $pages, '@translator', $clock], true, ['controller.service_arguments' => [[]]]],
            CheckoutController::class => [[$carts, '@'.CheckoutFlow::class, $accounts, $cookie, $guard, $context, $pages, '@translator', null, null, '@'.PaymentRetries::class], true, ['controller.service_arguments' => [[]]]],
            PaymentRetryController::class => [['@'.PaymentRetries::class, '@'.CheckoutFlow::class, $guard, $pages, '@translator'], true, ['controller.service_arguments' => [[]]]],
            ClaimController::class => [[$guard, $context, $pages, '@translator', null, null], true, ['controller.service_arguments' => [[]]]],
            AccountController::class => [[$orderList, $context, $pages, $guard, '@translator', '@?security.authorization_checker', '@'.PaymentRetries::class], true, ['controller.service_arguments' => [[]]]],
            OrderVoter::class => [[$accounts, $orderList], false, ['security.voter' => [[]]]],
            CartComponent::class => [[$carts, $cookie, $guard, '@request_stack', '@translator'], false, []],
        ];

        foreach ($expected as $id => [$arguments, $public, $tags]) {
            $definition = $container->getDefinition($id);
            self::assertSame($arguments, $this->arguments($definition), $id);
            self::assertSame($public, $definition->isPublic(), $id);
            self::assertSame($tags, $definition->getTags(), $id);
        }

        self::assertTrue($container->getDefinition(CartComponent::class)->isAutoconfigured());
        self::assertFalse($container->getDefinition(CartController::class)->isAutoconfigured());
    }

    public function testTheContractsAreAnsweredByTheAdapters(): void
    {
        $container = $this->load([]);

        $aliases = [
            UnitOfWork::class => [DoctrineUnitOfWork::class, false],
            CartRepository::class => [DoctrineCartRepository::class, true],
            CheckoutRepository::class => [DoctrineCheckoutRepository::class, true],
            CustomerOrders::class => [DoctrineCustomerOrders::class, false],
            OrderNumbers::class => [RandomOrderNumbers::class, false],
            TaxZones::class => [ConfiguredTaxZones::class, false],
            CustomerAccounts::class => [UserIdentifierAccounts::class, false],
            CustomerGroups::class => [NoCustomerGroups::class, false],
            DeliveryOptionSource::class => [NoDeliveryOptions::class, false],
        ];

        foreach ($aliases as $id => [$target, $public]) {
            self::assertSame($target, (string) $container->getAlias($id), $id);
            self::assertSame($public, $container->getAlias($id)->isPublic(), $id);
        }
    }

    public function testTheSettingsReachTheServicesThatUseThem(): void
    {
        $container = $this->load([[
            'channel' => 'web',
            'payment_methods' => ['card', 'interac'],
            'page_size' => 12,
            'max_quantity' => 5,
            'categories' => ['dice-sets' => 'Dice'],
            'layout' => 'base.html.twig',
            'order_number_prefix' => 'X-',
            'cookie' => ['name' => 'basket', 'secure' => false],
            'cart_idle_days' => 10,
            'guest_retention_days' => 20,
            'tax_zones' => ['CA' => 'CA'],
            'login_route' => 'app_login',
        ]]);

        self::assertSame(['X-'], $this->arguments($container->getDefinition(RandomOrderNumbers::class)));
        self::assertSame([['CA' => 'CA']], $container->getDefinition(ConfiguredTaxZones::class)->getArguments());
        self::assertSame(5, $container->getDefinition(Carts::class)->getArgument(9));
        self::assertSame(['card', 'interac'], $container->getDefinition(CheckoutFlow::class)->getArgument(8));
        self::assertSame(10, $container->getDefinition(CartSweeper::class)->getArgument(4));
        self::assertSame(20, $container->getDefinition(GuestDetailsRetention::class)->getArgument(3));
        self::assertSame(['basket', false, 10], $container->getDefinition(CartCookie::class)->getArguments());
        self::assertSame('web', $container->getDefinition(StorefrontContext::class)->getArgument(3));
        self::assertSame('base.html.twig', $container->getDefinition(Pages::class)->getArgument(3));
        self::assertSame([['dice-sets' => 'Dice'], 12], \array_slice($container->getDefinition(CatalogueController::class)->getArguments(), 4));
        self::assertSame('app_login', $container->getDefinition(ClaimController::class)->getArgument(5));
    }

    public function testTheLogisticsOfTheShopAnswerTheDeliveryOptions(): void
    {
        self::assertTrue(class_exists(DeliveryOptions::class));
        $extension = new class extends Extension {
            public function load(array $configs, ContainerBuilder $container): void
            {
            }

            public function getAlias(): string
            {
                return 'phil_commerce_logistics';
            }
        };
        $container = new ContainerBuilder();
        $container->registerExtension($extension);
        $this->extension()->load([], $container);

        self::assertSame(LogisticsDeliveryOptions::class, (string) $container->getAlias(DeliveryOptionSource::class));
        self::assertSame(['@'.DeliveryOptions::class], $this->arguments($container->getDefinition(LogisticsDeliveryOptions::class)));
        self::assertFalse($container->getDefinition(LogisticsDeliveryOptions::class)->isPublic());
    }

    public function testTheStockOfTheShopIsReservedOnceTheKernelHasTheLogistics(): void
    {
        $container = new ContainerBuilder();
        $container->setParameter('kernel.bundles', ['PhilCommerceLogisticsBundle' => PhilCommerceLogisticsBundle::class]);
        $this->extension()->load([], $container);

        self::assertSame(LogisticsOrderStock::class, (string) $container->getAlias(OrderStock::class));
        self::assertSame(['@'.OrderReservations::class], $this->arguments($container->getDefinition(LogisticsOrderStock::class)));

        $alone = new ContainerBuilder();
        $alone->setParameter('kernel.bundles', []);
        $this->extension()->load([], $alone);
        self::assertFalse($alone->has(OrderStock::class));
    }

    public function testTheLogisticsGiveWayToTheServiceTheApplicationNames(): void
    {
        $extension = new class extends Extension {
            public function load(array $configs, ContainerBuilder $container): void
            {
            }

            public function getAlias(): string
            {
                return 'phil_commerce_logistics';
            }
        };
        $container = new ContainerBuilder();
        $container->registerExtension($extension);
        $this->extension()->load([['delivery_options' => 'app.delivery']], $container);

        self::assertSame('app.delivery', (string) $container->getAlias(DeliveryOptionSource::class));
        self::assertFalse($container->has(LogisticsDeliveryOptions::class));
    }

    public function testTheClaimsAreWired(): void
    {
        self::assertTrue(class_exists(AccessLinks::class));
        $container = $this->load([['claims' => ['page_url' => self::CLAIMS_PAGE, 'key' => str_repeat('k', 32), 'from' => 'shop@example.com', 'connection' => 'shop', 'valid_days' => 3]]]);
        $prefix = 'phil_commerce_storefront.claims.';

        $expected = [
            $prefix.'store' => [DbalInvitationStore::class, ['@doctrine.dbal.shop_connection'], false],
            $prefix.'hasher' => [TokenHasher::class, [str_repeat('k', 32)], false],
            $prefix.'page' => [Url::class, [self::CLAIMS_PAGE, true], false],
            $prefix.'format' => [LinkFormat::class, ['@'.$prefix.'page'], false],
            $prefix.'links' => [AccessLinks::class, ['@'.$prefix.'store', '@'.$prefix.'hasher', '@'.$prefix.'format', '@clock'], false],
            AccessLinksClaimLinks::class => [AccessLinksClaimLinks::class, ['@'.$prefix.'links', '@clock'], false],
            MailerClaimLinkSender::class => [MailerClaimLinkSender::class, ['@mailer.transports', '@twig', '@translator', 'shop@example.com'], false],
            GuestClaims::class => [GuestClaims::class, [
                '@'.ClaimLinks::class,
                '@'.ClaimLinkSender::class,
                '@'.CheckoutRepository::class,
                '@'.OrderRepository::class,
                '@'.UnitOfWork::class,
                '@clock',
                3,
            ], true],
            SendClaimLinkHandler::class => [SendClaimLinkHandler::class, ['@'.GuestClaims::class], false],
            ImmediateClaimLinkRequests::class => [ImmediateClaimLinkRequests::class, ['@'.SendClaimLinkHandler::class], false],
        ];

        foreach ($expected as $id => [$class, $arguments, $public]) {
            $definition = $container->getDefinition($id);
            self::assertSame($class, $definition->getClass() ?? $id, $id);
            self::assertSame($arguments, $this->arguments($definition), $id);
            self::assertSame($public, $definition->isPublic(), $id);
        }

        self::assertSame([Url::class, 'fromString'], $container->getDefinition($prefix.'page')->getFactory());
        self::assertSame(AccessLinksClaimLinks::class, (string) $container->getAlias(ClaimLinks::class));
        self::assertSame(MailerClaimLinkSender::class, (string) $container->getAlias(ClaimLinkSender::class));
        self::assertSame('@'.GuestClaims::class, $this->arguments($container->getDefinition(CheckoutController::class))[8]);
        self::assertSame('@'.GuestClaims::class, $this->arguments($container->getDefinition(ClaimController::class))[4]);
        self::assertSame('@'.ClaimLinkRequests::class, $this->arguments($container->getDefinition(CheckoutController::class))[9]);
        self::assertSame(ImmediateClaimLinkRequests::class, (string) $container->getAlias(ClaimLinkRequests::class));
        self::assertSame([], $container->getDefinition(SendClaimLinkHandler::class)->getTags(), 'Without a bus, the link goes during the request.');
        self::assertFalse($container->has(MessengerClaimLinkRequests::class));
    }

    /**
     * With a bus named, the request dispatches a message of identifiers, and the handler waits for it on that bus only.
     */
    public function testTheClaimsGoThroughTheBusTheyName(): void
    {
        $container = $this->load([['claims' => ['page_url' => self::CLAIMS_PAGE, 'key' => str_repeat('k', 32), 'from' => 'shop@example.com', 'bus' => 'app.command_bus']]]);

        self::assertSame(MessengerClaimLinkRequests::class, (string) $container->getAlias(ClaimLinkRequests::class));
        self::assertSame(['@app.command_bus'], $this->arguments($container->getDefinition(MessengerClaimLinkRequests::class)));
        self::assertFalse($container->getDefinition(MessengerClaimLinkRequests::class)->isPublic());
        self::assertSame(['messenger.message_handler' => [['bus' => 'app.command_bus', 'handles' => SendClaimLink::class]]], $container->getDefinition(SendClaimLinkHandler::class)->getTags());
        self::assertFalse($container->has(ImmediateClaimLinkRequests::class));
        self::assertSame('@'.ClaimLinkRequests::class, $this->arguments($container->getDefinition(CheckoutController::class))[9]);
    }

    public function testTheClaimsNeedTheirThreeSettings(): void
    {
        $settings = ['page_url' => self::CLAIMS_PAGE, 'key' => str_repeat('k', 32), 'from' => 'shop@example.com'];

        foreach (array_keys($settings) as $missing) {
            try {
                $this->load([['claims' => array_diff_key($settings, [$missing => true])]]);
                self::fail(\sprintf('The claims are refused without their %s.', $missing));
            } catch (InvalidConfigurationException $refused) {
                self::assertSame('phil_commerce_storefront.claims needs its page_url, key and from.', $refused->getMessage());
            }
        }
    }

    public function testTheCategoriesKeepTheirKeysAsWritten(): void
    {
        $container = $this->load([['categories' => ['dice-sets' => 'Dice', 'Mini_s' => 'Minis']]]);

        self::assertSame(['dice-sets' => 'Dice', 'Mini_s' => 'Minis'], $container->getDefinition(CatalogueController::class)->getArgument(4));
    }

    /**
     * @return iterable<string, array{array<string, mixed>, string, int, int, int}>
     */
    public static function bounds(): iterable
    {
        $claims = ['page_url' => self::CLAIMS_PAGE, 'key' => 'kkkkkkkkkkkkkkkkkkkkkkkkkkkkkkkk', 'from' => 'shop@example.com'];

        yield 'page_size' => [[], 'page_size', 1, 60, 24];
        yield 'max_quantity' => [[], 'max_quantity', 1, 9999, 99];
        yield 'cart_idle_days' => [[], 'cart_idle_days', 1, \PHP_INT_MAX, 30];
        yield 'guest_retention_days' => [[], 'guest_retention_days', 1, \PHP_INT_MAX, 365];
        yield 'claims valid_days' => [['claims' => $claims], 'claims.valid_days', 1, 90, 7];
    }

    /**
     * @param array<string, mixed> $base
     */
    #[DataProvider('bounds')]
    public function testTheBoundsOfTheNumbers(array $base, string $key, int $min, int $max, int $default): void
    {
        self::assertSame($default, $this->read($base, $key, null));
        self::assertSame($min, $this->read($base, $key, $min));
        self::assertSame($max, $this->read($base, $key, $max));
        self::assertTrue($this->refuses($base, $key, $min - 1), \sprintf('%s below %d.', $key, $min));

        if (\PHP_INT_MAX !== $max) {
            self::assertTrue($this->refuses($base, $key, $max + 1), \sprintf('%s above %d.', $key, $max));
        }
    }

    /**
     * @param array<string, mixed> $base
     *
     * @return list<array<string, mixed>>
     */
    private function configuration(array $base, string $key, ?int $value): array
    {
        if (null === $value) {
            return [$base];
        }

        $path = explode('.', $key);

        if (1 === \count($path)) {
            return [[...$base, $key => $value]];
        }

        $section = $base[$path[0]] ?? [];
        self::assertIsArray($section);
        $base[$path[0]] = [...$section, $path[1] => $value];

        return [$base];
    }

    /**
     * @param array<string, mixed> $base
     */
    private function read(array $base, string $key, ?int $value): int
    {
        $container = $this->load($this->configuration($base, $key, $value));
        $read = match ($key) {
            'page_size' => $container->getDefinition(CatalogueController::class)->getArgument(5),
            'max_quantity' => $container->getDefinition(Carts::class)->getArgument(9),
            'cart_idle_days' => $container->getDefinition(CartSweeper::class)->getArgument(4),
            'guest_retention_days' => $container->getDefinition(GuestDetailsRetention::class)->getArgument(3),
            default => $container->getDefinition(GuestClaims::class)->getArgument(6),
        };
        self::assertIsInt($read);

        return $read;
    }

    /**
     * @param array<string, mixed> $base
     */
    private function refuses(array $base, string $key, int $value): bool
    {
        try {
            $this->load($this->configuration($base, $key, $value));
        } catch (InvalidConfigurationException) {
            return true;
        }

        return false;
    }

    /**
     * @return list<mixed> the arguments, with a reference shown as `@id` (`@?id` when it may be missing) and a tagged
     *                     iterator as `tagged:tag`
     */
    private function arguments(Definition $definition): array
    {
        return array_values(array_map(static function (mixed $argument): mixed {
            if ($argument instanceof TaggedIteratorArgument) {
                return 'tagged:'.$argument->getTag();
            }

            if ($argument instanceof Reference) {
                return (ContainerInterface::NULL_ON_INVALID_REFERENCE === $argument->getInvalidBehavior() ? '@?' : '@').$argument;
            }

            return $argument;
        }, $definition->getArguments()));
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

    private function extension(): Extension
    {
        $extension = new PhilCommerceStorefrontBundle()->getContainerExtension();
        self::assertInstanceOf(Extension::class, $extension);

        return $extension;
    }
}
