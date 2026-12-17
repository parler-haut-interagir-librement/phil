<?php

declare(strict_types=1);

namespace Phil\CommerceStorefrontBundle;

use Override;
use Phil\CommerceStorefrontBundle\Infrastructure\DependencyInjection\CsrfProtectionPass;
use Phil\CommerceStorefrontBundle\Infrastructure\DependencyInjection\StorefrontServices;
use Phil\CommerceStorefrontBundle\Infrastructure\Http\CartCookie;
use Phil\CommerceStorefrontBundle\Infrastructure\Http\StorefrontGuard;
use Symfony\Component\Config\Definition\Configurator\DefinitionConfigurator;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Kernel\AbstractBundle;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;

/**
 * The storefront of a shop on `phil/commerce-bundle` and `phil/commerce-catalog-bundle`: the list of a channel's
 * products with its filters, the products' pages, the cart, checkout with or without an account, the claim of a
 * guest's order afterwards, and the customer's orders — plain pages that work without JavaScript, with replaceable
 * Twig templates and a Live Component for the cart.
 *
 * ```yaml
 * phil_commerce_storefront:
 *     payment_methods: [card]
 *     tax_zones: { CA-QC: QC, CA: CA }
 * ```
 */
final class PhilCommerceStorefrontBundle extends AbstractBundle
{
    public const string STYLES_DIR = __DIR__.'/../assets/styles';

    #[Override]
    protected string $extensionAlias = 'phil_commerce_storefront';

    #[Override]
    public function build(ContainerBuilder $container): void
    {
        $container->addCompilerPass(new CsrfProtectionPass());
    }

    #[Override]
    public function configure(DefinitionConfigurator $definition): void
    {
        $definition->rootNode()
            ->children()
                ->scalarNode('channel')
                    ->info("The code of the channel the storefront sells through; the one answering on the request's host when null.")
                    ->defaultNull()
                ->end()
                ->arrayNode('payment_methods')
                    ->info('The payment methods a buyer chooses among, each answered by a PaymentGateway of the core (card, interac...).')
                    ->scalarPrototype()->cannotBeEmpty()->end()
                ->end()
                ->integerNode('page_size')->info('The products of a page of the list.')->min(1)->max(60)->defaultValue(24)->end()
                ->integerNode('max_quantity')->info('The most units of one line of a cart.')->min(1)->max(9999)->defaultValue(99)->end()
                ->arrayNode('categories')
                    ->info("The categories offered as a filter of the list: key of the catalogue's classification → label (a translation key or a text).")
                    ->useAttributeAsKey('key')
                    ->normalizeKeys(false)
                    ->scalarPrototype()->end()
                ->end()
                ->scalarNode('layout')->info("The template the storefront's pages extend.")->cannotBeEmpty()->defaultValue('@PhilCommerceStorefront/layout.html.twig')->end()
                ->scalarNode('order_number_prefix')->info("The prefix of the random numbers of new carts' orders.")->defaultValue('W-')->end()
                ->arrayNode('cookie')
                    ->addDefaultsIfNotSet()
                    ->children()
                        ->scalarNode('name')->cannotBeEmpty()->defaultValue(CartCookie::DEFAULT_NAME)->end()
                        ->booleanNode('secure')->info('Sent over HTTPS only; to turn off for a local server without TLS.')->defaultTrue()->end()
                    ->end()
                ->end()
                ->integerNode('cart_idle_days')->info('How long a cart nobody touched, and never taken to checkout, is kept.')->min(1)->defaultValue(30)->end()
                ->integerNode('guest_retention_days')->info('How long after the placement the email and shipping addresses given at checkout are kept.')->min(1)->defaultValue(365)->end()
                ->arrayNode('tax_zones')
                    ->info('The tax zone of a shipping address: "CA-QC" (country and region) or "CA" (country) → zone of phil_commerce.tax_rates.')
                    ->useAttributeAsKey('subdivision')
                    ->normalizeKeys(false)
                    ->scalarPrototype()->cannotBeEmpty()->end()
                ->end()
                ->scalarNode('customer_accounts')->info('The CustomerAccounts service; the user identifier as the customer, and no record made, when null.')->defaultNull()->end()
                ->scalarNode('delivery_options')->info("The DeliveryOptionSource service; phil/commerce-logistics-bundle's when it is installed, none otherwise.")->defaultNull()->end()
                ->scalarNode('login_route')->info("The route a claim link's page sends a visitor to sign in.")->defaultNull()->end()
                ->arrayNode('claims')
                    ->info("One-time links that attach a guest's order to an account afterwards, with phil/access-links and Symfony Mailer.")
                    ->canBeEnabled()
                    ->children()
                        ->scalarNode('page_url')->info('The absolute address of the claim page, the route phil_commerce_storefront_claim.')->defaultNull()->end()
                        ->scalarNode('key')->info('The secret key the tokens are hashed with, 32 bytes or more.')->defaultNull()->end()
                        ->scalarNode('from')->info('The address the links are sent from.')->defaultNull()->end()
                        ->scalarNode('connection')->info('The Doctrine connection of the tables of phil/access-links.')->cannotBeEmpty()->defaultValue('default')->end()
                        ->integerNode('valid_days')->min(1)->max(90)->defaultValue(7)->end()
                        ->scalarNode('bus')->info('The message bus a SendClaimLink goes to, such as "messenger.bus.default"; the link is sent during the request when null.')->defaultNull()->end()
                    ->end()
                ->end()
            ->end();
    }

    #[Override]
    public function prependExtension(ContainerConfigurator $container, ContainerBuilder $builder): void
    {
        if ($builder->hasExtension('framework')) {
            $container->extension('framework', ['csrf_protection' => ['stateless_token_ids' => [StorefrontGuard::TOKEN_ID]]]);
        }

        // AssetMapperBundle has its own extension since Symfony 8.2; `framework.asset_mapper` is only an alias of it.
        if ($builder->hasExtension('asset_mapper')) {
            $container->extension('asset_mapper', ['paths' => [self::STYLES_DIR => 'phil-commerce-storefront']]);
        }

        if ($builder->hasExtension('doctrine')) {
            $container->extension('doctrine', ['orm' => ['mappings' => ['PhilCommerceStorefrontBundle' => [
                'type' => 'attribute',
                'is_bundle' => false,
                'dir' => __DIR__.'/Domain/Model',
                'prefix' => 'Phil\CommerceStorefrontBundle\Domain\Model',
            ]]]]);
        }
    }

    /**
     * @param array<array-key, mixed> $config the configuration, processed by the tree above
     */
    #[Override]
    public function loadExtension(array $config, ContainerConfigurator $container, ContainerBuilder $builder): void
    {
        /** @var array{channel: ?string, payment_methods: list<string>, page_size: int, max_quantity: int, categories: array<string, string>, layout: string, order_number_prefix: string, cookie: array{name: string, secure: bool}, cart_idle_days: int, guest_retention_days: int, tax_zones: array<string, string>, customer_accounts: ?string, delivery_options: ?string, login_route: ?string, claims: array{enabled: bool, page_url: ?string, key: ?string, from: ?string, connection: string, valid_days: int, bus: ?string}} $config */
        StorefrontServices::register($container, $builder, $config);
    }
}
