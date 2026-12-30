<?php

declare(strict_types=1);

namespace Phil\CommerceStorefrontBundle\Infrastructure\DependencyInjection;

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
use Phil\Url\Url;
use Symfony\Component\Config\Definition\Exception\InvalidConfigurationException;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;
use Symfony\Component\DependencyInjection\Loader\Configurator\ServiceConfigurator;
use Symfony\Component\HttpKernel\KernelEvents;

use function Symfony\Component\DependencyInjection\Loader\Configurator\service;
use function Symfony\Component\DependencyInjection\Loader\Configurator\tagged_iterator;

/**
 * The services of the storefront, from its processed configuration: the application layer on the core's and the
 * catalogue's public services — payment links included, for paying an order again —, its Doctrine adapters, the controllers, the cart's Live Component, and the optional
 * pieces — the claim links, the delivery options of the logistics module — when their packages are there.
 */
final class StorefrontServices
{
    private function __construct()
    {
    }

    /**
     * @param array{channel: ?string, payment_methods: list<string>, page_size: int, max_quantity: int, categories: array<string, string>, layout: string, order_number_prefix: string, cookie: array{name: string, secure: bool}, cart_idle_days: int, guest_retention_days: int, tax_zones: array<string, string>, customer_accounts: ?string, delivery_options: ?string, login_route: ?string, claims: array{enabled: bool, page_url: ?string, key: ?string, from: ?string, connection: string, valid_days: int, bus: ?string}} $config
     */
    public static function register(ContainerConfigurator $container, ContainerBuilder $builder, array $config): void
    {
        $services = $container->services();
        $entityManager = service('doctrine.orm.entity_manager');
        $clock = service('clock');

        $services->set(DoctrineUnitOfWork::class)->args([$entityManager]);
        $services->alias(UnitOfWork::class, DoctrineUnitOfWork::class);
        $services->set(DoctrineCartRepository::class)->args([$entityManager]);
        $services->alias(CartRepository::class, DoctrineCartRepository::class)->public();
        $services->set(DoctrineCheckoutRepository::class)->args([$entityManager]);
        $services->alias(CheckoutRepository::class, DoctrineCheckoutRepository::class)->public();
        $services->set(DoctrineCustomerOrders::class)->args([$entityManager]);
        $services->set(BinaryKeysListener::class)->tag('doctrine.event_listener', ['event' => 'loadClassMetadata']);
        $services->alias(CustomerOrders::class, DoctrineCustomerOrders::class);

        $services->set(RandomOrderNumbers::class)->args([$config['order_number_prefix']]);
        $services->alias(OrderNumbers::class, RandomOrderNumbers::class);
        $services->set(ConfiguredTaxZones::class)->args([$config['tax_zones']]);
        $services->alias(TaxZones::class, ConfiguredTaxZones::class);
        $services->set(UserIdentifierAccounts::class);
        $services->alias(CustomerAccounts::class, $config['customer_accounts'] ?? UserIdentifierAccounts::class);
        $services->set(NoCustomerGroups::class);
        $services->alias(CustomerGroups::class, NoCustomerGroups::class);
        $services->set(NoDeliveryOptions::class);

        if (null !== $config['delivery_options']) {
            $services->alias(DeliveryOptionSource::class, $config['delivery_options']);
        } elseif (class_exists(DeliveryOptions::class) && $builder->hasExtension('phil_commerce_logistics')) {
            $services->set(LogisticsDeliveryOptions::class)->args([service(DeliveryOptions::class)]);
            $services->alias(DeliveryOptionSource::class, LogisticsDeliveryOptions::class);
        } else {
            $services->alias(DeliveryOptionSource::class, NoDeliveryOptions::class);
        }

        // An order placed holds its units without a setting; an application's own service of this name replaces it.
        if (class_exists(OrderReservations::class) && self::isEnabled($builder, 'PhilCommerceLogisticsBundle')) {
            $services->set(LogisticsOrderStock::class)->args([service(OrderReservations::class)]);
            $services->alias(OrderStock::class, LogisticsOrderStock::class);
        }

        $services->set(DisplayPrices::class)->args([
            tagged_iterator(PhilCommerceBundle::SELLABLE_RESOLVER_TAG),
            tagged_iterator(PhilCommerceBundle::UNIT_PRICE_RESOLVER_TAG),
            tagged_iterator(PhilCommerceBundle::SMALLEST_QUANTITY_TAG),
        ]);
        $services->set(Catalogue::class)->args([service(ProductListing::class), service(ProductClassification::class)->nullOnInvalid()]);
        $services->set(ProductDetails::class)->args([
            service(ProductRepository::class),
            service(ProductAccess::class),
            service(ProductVariants::class),
            service(ProductTexts::class),
            service(DisplayPrices::class),
            $clock,
        ]);
        $services->set(Carts::class)->args([
            service(CartRepository::class),
            service(OrderRepository::class),
            service(Channels::class),
            service(OrderModifier::class),
            service(OrderNumbers::class),
            service(ProductRepository::class),
            service(ProductAccess::class),
            service(UnitOfWork::class),
            $clock,
            $config['max_quantity'],
        ])->public();
        $services->set(CheckoutFlow::class)->args([
            service(CheckoutRepository::class),
            service(OrderModifier::class),
            service(Payments::class),
            service(DeliveryOptionSource::class),
            service(TaxZones::class),
            service(CustomerAccounts::class),
            service(UnitOfWork::class),
            $clock,
            $config['payment_methods'],
            service(PaymentMethods::class),
            service(OrderStock::class)->nullOnInvalid(),
        ])->public();
        $services->set(PaymentRetries::class)->args([
            service(PaymentLinks::class),
            service(Payments::class),
            service(CheckoutFlow::class),
            service(UnitOfWork::class),
            $clock,
        ])->public();
        $services->set(CustomerOrderList::class)->args([service(CustomerOrders::class), service(OrderRepository::class), service(CheckoutRepository::class)]);
        $services->set(CartSweeper::class)->args([service(CartRepository::class), service(OrderRepository::class), service(UnitOfWork::class), $clock, $config['cart_idle_days']])->public();
        $services->set(GuestDetailsRetention::class)->args([service(CheckoutRepository::class), service(UnitOfWork::class), $clock, $config['guest_retention_days']])->public();
        $services->set(SweepCartsCommand::class)->args([service(CartSweeper::class), service(GuestDetailsRetention::class)])->tag('console.command');

        if ($config['claims']['enabled']) {
            self::claims($container, $config['claims']);
        }

        $claims = $config['claims']['enabled'] ? service(GuestClaims::class) : null;
        $claimRequests = $config['claims']['enabled'] ? service(ClaimLinkRequests::class) : null;

        $services->set(CartCookie::class)->args([$config['cookie']['name'], $config['cookie']['secure'], $config['cart_idle_days']]);
        $services->set(StorefrontGuard::class)->args([service(CsrfProtectionPass::TOKEN_MANAGER)]);
        $services->set(StorefrontContext::class)->args([
            service(Channels::class),
            service(CustomerAccounts::class),
            service('security.token_storage')->nullOnInvalid(),
            $config['channel'],
            service(CustomerGroups::class),
        ]);
        $services->set(Pages::class)->args([service('twig'), service('router'), service(StorefrontGuard::class), $config['layout']]);
        // After the session listener (-1000), which would make a page cacheable again for a while.
        $services->set(PrivatePages::class)->tag('kernel.event_listener', ['event' => KernelEvents::RESPONSE, 'priority' => -1100]);

        $controller = static fn (string $class, array $arguments): ServiceConfigurator => $services->set($class)->args($arguments)->public()->tag('controller.service_arguments');
        $controller(CatalogueController::class, [service(Catalogue::class), service(ProductDetails::class), service(StorefrontContext::class), service(Pages::class), $config['categories'], $config['page_size']]);
        $controller(CartController::class, [service(Carts::class), service(CartCookie::class), service(StorefrontGuard::class), service(StorefrontContext::class), service(Pages::class), service('translator'), $clock]);
        $controller(CheckoutController::class, [service(Carts::class), service(CheckoutFlow::class), service(CustomerAccounts::class), service(CartCookie::class), service(StorefrontGuard::class), service(StorefrontContext::class), service(Pages::class), service('translator'), $claims, $claimRequests, service(PaymentRetries::class)]);
        $controller(PaymentRetryController::class, [service(PaymentRetries::class), service(CheckoutFlow::class), service(StorefrontGuard::class), service(Pages::class), service('translator')]);
        $controller(ClaimController::class, [service(StorefrontGuard::class), service(StorefrontContext::class), service(Pages::class), service('translator'), $claims, $config['login_route']]);
        $controller(AccountController::class, [service(CustomerOrderList::class), service(StorefrontContext::class), service(Pages::class), service(StorefrontGuard::class), service('translator'), service('security.authorization_checker')->nullOnInvalid(), service(PaymentRetries::class)]);

        $services->set(OrderVoter::class)->args([service(CustomerAccounts::class), service(CustomerOrderList::class)])->tag('security.voter');
        $services->set(CartComponent::class)
            ->args([service(Carts::class), service(CartCookie::class), service(StorefrontGuard::class), service('request_stack'), service('translator')])
            ->autoconfigure();
    }

    /**
     * @param array{enabled: bool, page_url: ?string, key: ?string, from: ?string, connection: string, valid_days: int, bus: ?string} $claims
     */
    private static function claims(ContainerConfigurator $container, array $claims): void
    {
        if (!class_exists(AccessLinks::class)) {
            throw new InvalidConfigurationException('phil_commerce_storefront.claims needs phil/access-links: composer require phil/access-links.');
        }

        if (null === $claims['page_url'] || null === $claims['key'] || null === $claims['from']) {
            throw new InvalidConfigurationException('phil_commerce_storefront.claims needs its page_url, key and from.');
        }

        $services = $container->services();
        $services->set('phil_commerce_storefront.claims.store', DbalInvitationStore::class)->args([service(\sprintf('doctrine.dbal.%s_connection', $claims['connection']))]);
        $services->set('phil_commerce_storefront.claims.hasher', TokenHasher::class)->args([$claims['key']]);
        $services->set('phil_commerce_storefront.claims.page', Url::class)->factory([Url::class, 'fromString'])->args([$claims['page_url'], true]);
        $services->set('phil_commerce_storefront.claims.format', LinkFormat::class)->args([service('phil_commerce_storefront.claims.page')]);
        $services->set('phil_commerce_storefront.claims.links', AccessLinks::class)->args([
            service('phil_commerce_storefront.claims.store'),
            service('phil_commerce_storefront.claims.hasher'),
            service('phil_commerce_storefront.claims.format'),
            service('clock'),
        ]);
        $services->set(AccessLinksClaimLinks::class)->args([service('phil_commerce_storefront.claims.links'), service('clock')]);
        $services->alias(ClaimLinks::class, AccessLinksClaimLinks::class);
        $services->set(MailerClaimLinkSender::class)->args([service('mailer.transports'), service('twig'), service('translator'), $claims['from']]);
        $services->alias(ClaimLinkSender::class, MailerClaimLinkSender::class);
        $services->set(GuestClaims::class)->args([
            service(ClaimLinks::class),
            service(ClaimLinkSender::class),
            service(CheckoutRepository::class),
            service(OrderRepository::class),
            service(UnitOfWork::class),
            service('clock'),
            $claims['valid_days'],
        ])->public();
        $handler = $services->set(SendClaimLinkHandler::class)->args([service(GuestClaims::class)]);

        if (null === $claims['bus']) {
            $services->set(ImmediateClaimLinkRequests::class)->args([service(SendClaimLinkHandler::class)]);
            $services->alias(ClaimLinkRequests::class, ImmediateClaimLinkRequests::class);

            return;
        }

        $handler->tag('messenger.message_handler', ['bus' => $claims['bus'], 'handles' => SendClaimLink::class]);
        $services->set(MessengerClaimLinkRequests::class)->args([service($claims['bus'])]);
        $services->alias(ClaimLinkRequests::class, MessengerClaimLinkRequests::class);
    }

    /**
     * Whether the kernel enables a bundle; read from the kernel's parameter, since the container an extension loads
     * into knows no other extension.
     */
    private static function isEnabled(ContainerBuilder $builder, string $bundle): bool
    {
        $bundles = $builder->getParameterBag()->all()['kernel.bundles'] ?? null;

        return \is_array($bundles) && isset($bundles[$bundle]);
    }
}
