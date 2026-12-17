<?php

declare(strict_types=1);

namespace Phil\CommerceStorefrontBundle\Tests\Unit;

use Phil\CommerceStorefrontBundle\Application\CheckoutFlow;
use Phil\CommerceStorefrontBundle\Application\ConfiguredTaxZones;
use Phil\CommerceStorefrontBundle\Application\Contract\CustomerAccounts;
use Phil\CommerceStorefrontBundle\Application\Contract\DeliveryOptionSource;
use Phil\CommerceStorefrontBundle\Application\GuestClaims;
use Phil\CommerceStorefrontBundle\Application\NoDeliveryOptions;
use Phil\CommerceStorefrontBundle\Application\UserIdentifierAccounts;
use Phil\CommerceStorefrontBundle\Infrastructure\DependencyInjection\CsrfProtectionPass;
use Phil\CommerceStorefrontBundle\Infrastructure\DependencyInjection\StorefrontServices;
use Phil\CommerceStorefrontBundle\Infrastructure\Http\CartCookie;
use Phil\CommerceStorefrontBundle\Infrastructure\Http\PrivatePages;
use Phil\CommerceStorefrontBundle\Infrastructure\Http\StorefrontGuard;
use Phil\CommerceStorefrontBundle\PhilCommerceStorefrontBundle;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Config\Definition\Exception\InvalidConfigurationException;
use Symfony\Component\DependencyInjection\Compiler\CompilerPassInterface;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Exception\LogicException;
use Symfony\Component\DependencyInjection\Extension\ExtensionInterface;
use Symfony\Component\DependencyInjection\Reference;

/**
 * The configuration of the storefront and the services it registers from it.
 */
#[CoversClass(PhilCommerceStorefrontBundle::class)]
#[CoversClass(StorefrontServices::class)]
#[CoversClass(CsrfProtectionPass::class)]
final class PhilCommerceStorefrontBundleTest extends TestCase
{
    public function testTheAlias(): void
    {
        self::assertSame('phil_commerce_storefront', $this->extension()->getAlias());
    }

    public function testTheDefaults(): void
    {
        $container = $this->load([]);

        self::assertSame([[]], $container->getDefinition(ConfiguredTaxZones::class)->getArguments());
        self::assertSame(UserIdentifierAccounts::class, (string) $container->getAlias(CustomerAccounts::class));
        self::assertSame(NoDeliveryOptions::class, (string) $container->getAlias(DeliveryOptionSource::class));
        self::assertSame([], $container->getDefinition(CheckoutFlow::class)->getArgument(8));
        self::assertSame([CartCookie::DEFAULT_NAME, true, 30], $container->getDefinition(CartCookie::class)->getArguments());
        self::assertFalse($container->has(GuestClaims::class));
        self::assertSame([['event' => 'kernel.response', 'priority' => -1100]], $container->getDefinition(PrivatePages::class)->getTag('kernel.event_listener'));
    }

    public function testTheKeysOfTheMapsAreKeptAsWritten(): void
    {
        $container = $this->load([[
            'tax_zones' => ['CA-QC' => 'QC', 'CA' => 'CA'],
            'payment_methods' => ['card'],
            'customer_accounts' => 'app.accounts',
            'delivery_options' => 'app.delivery',
            'cookie' => ['name' => 'cart', 'secure' => false],
            'cart_idle_days' => 7,
        ]]);

        self::assertSame([['CA-QC' => 'QC', 'CA' => 'CA']], $container->getDefinition(ConfiguredTaxZones::class)->getArguments());
        self::assertSame(['card'], $container->getDefinition(CheckoutFlow::class)->getArgument(8));
        self::assertSame('app.accounts', (string) $container->getAlias(CustomerAccounts::class));
        self::assertSame('app.delivery', (string) $container->getAlias(DeliveryOptionSource::class));
        self::assertSame(['cart', false, 7], $container->getDefinition(CartCookie::class)->getArguments());
    }

    public function testClaimsNeedTheirSettings(): void
    {
        $this->expectException(InvalidConfigurationException::class);
        $this->expectExceptionMessageIsOrContains('page_url, key and from');

        $this->load([['claims' => ['enabled' => true, 'page_url' => 'https://shop.example/claim']]]);
    }

    public function testClaimsAreRegisteredWithTheirSettings(): void
    {
        $container = $this->load([['claims' => ['page_url' => 'https://shop.example/claim', 'key' => str_repeat('k', 32), 'from' => 'shop@example.com', 'valid_days' => 3]]]);

        self::assertTrue($container->has(GuestClaims::class));
        self::assertSame(3, $container->getDefinition(GuestClaims::class)->getArgument(6));
        $store = $container->getDefinition('phil_commerce_storefront.claims.store')->getArgument(0);
        self::assertInstanceOf(Reference::class, $store);
        self::assertSame('doctrine.dbal.default_connection', (string) $store);
    }

    public function testTheCsrfProtectionIsRequired(): void
    {
        $this->expectException(LogicException::class);
        $this->expectExceptionMessageIsOrContains(StorefrontGuard::TOKEN_ID);

        new CsrfProtectionPass()->process(new ContainerBuilder());
    }

    public function testTheCsrfProtectionPassesWhenThere(): void
    {
        $container = new ContainerBuilder();
        $container->register(CsrfProtectionPass::TOKEN_MANAGER);
        new CsrfProtectionPass()->process($container);

        self::assertTrue($container->has(CsrfProtectionPass::TOKEN_MANAGER));
    }

    public function testTheBundleAddsItsPass(): void
    {
        $container = new ContainerBuilder();
        new PhilCommerceStorefrontBundle()->build($container);

        self::assertCount(1, array_filter($container->getCompilerPassConfig()->getPasses(), static fn (CompilerPassInterface $pass): bool => $pass instanceof CsrfProtectionPass));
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
        $extension = new PhilCommerceStorefrontBundle()->getContainerExtension();
        self::assertInstanceOf(ExtensionInterface::class, $extension);

        return $extension;
    }
}
