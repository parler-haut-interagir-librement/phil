<?php

declare(strict_types=1);

namespace Phil\CommerceStripeBundle;

use Override;
use Phil\CommerceStripeBundle\Infrastructure\DependencyInjection\StripeServices;
use Phil\CommerceStripeBundle\Infrastructure\Stripe\StripeApi;
use Phil\CommerceStripeBundle\Infrastructure\Stripe\WebhookSignature;
use Symfony\Component\Config\Definition\Configurator\DefinitionConfigurator;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Kernel\AbstractBundle;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;

/**
 * Stripe for phil/commerce-bundle and phil/commerce-pos-bundle: a payment gateway for the payments made online, by a
 * PaymentIntent or a hosted Checkout page, and a payment terminal adapter for Stripe Terminal readers driven from the
 * server, both on Stripe's REST API through phil/safe-http, with signed webhooks.
 *
 * ```yaml
 * phil_commerce_stripe:
 *     secret_key: '%env(STRIPE_SECRET_KEY)%'
 *     online:
 *         webhook_secrets: ['%env(STRIPE_WEBHOOK_SECRET)%']
 * ```
 *
 * @phpstan-import-type Config from StripeServices
 */
final class PhilCommerceStripeBundle extends AbstractBundle
{
    #[Override]
    protected string $extensionAlias = StripeServices::ALIAS;

    #[Override]
    public function configure(DefinitionConfigurator $definition): void
    {
        $definition->rootNode()
            ->children()
                ->booleanNode('enabled')->info("Registers the bundle's services.")->defaultTrue()->end()
                ->scalarNode('secret_key')->info('The secret or restricted key of the Stripe account, from Symfony secrets: "%env(STRIPE_SECRET_KEY)%".')->isRequired()->cannotBeEmpty()->end()
                ->scalarNode('api_version')->info("The version of Stripe's API the requests are written for; the webhook endpoints are created at the same.")->cannotBeEmpty()->defaultValue(StripeApi::DEFAULT_VERSION)->end()
                ->integerNode('webhook_tolerance')->info("The seconds a webhook's timestamp may be away from the clock.")->min(1)->max(3600)->defaultValue(WebhookSignature::DEFAULT_TOLERANCE)->end()
                ->scalarNode('http_client')->info('The HTTP client Stripe is called with, wrapped by phil/safe-http; its own by default.')->defaultNull()->end()
                ->scalarNode('clock')->info("The PSR-20 clock of the webhooks' timestamps.")->cannotBeEmpty()->defaultValue('clock')->end()
                ->arrayNode('online')
                    ->info('The payment gateway of phil/commerce-bundle, for the payments made online.')
                    ->addDefaultsIfNotSet()
                    ->children()
                        ->booleanNode('enabled')->info('Whether the gateway is registered.')->defaultTrue()->end()
                        ->arrayNode('methods')->info("Stripe's payment method types the gateway answers for, as the payments name their method.")->scalarPrototype()->cannotBeEmpty()->end()->defaultValue(['card'])->end()
                        ->arrayNode('webhook_secrets')->info('The signing secrets of its webhook endpoint, the next one too while it is rolled; an empty or null one is left out.')->scalarPrototype()->end()->end()
                        ->booleanNode('manual_capture')->info('Whether a PaymentIntent only authorizes, for Payments::capture() to take part or all of it later; not with a hosted Checkout.')->defaultFalse()->end()
                        ->arrayNode('checkout')
                            ->info('A hosted Checkout page instead of a PaymentIntent confirmed by the Payment Element.')
                            ->canBeEnabled()
                            ->children()
                                ->scalarNode('success_url')->info('Where the buyer goes once paid; "{order}" is the order number, "{CHECKOUT_SESSION_ID}" is left to Stripe.')->defaultNull()->end()
                                ->scalarNode('cancel_url')->info('Where the buyer goes back without paying; "{order}" is the order number.')->defaultNull()->end()
                                ->scalarNode('product_name')->info('What the page shows the buyer pays for; "{order}" is the order number.')->cannotBeEmpty()->defaultValue('Order {order}')->end()
                            ->end()
                        ->end()
                    ->end()
                ->end()
                ->arrayNode('terminal')
                    ->info('The payment terminal adapter of phil/commerce-pos-bundle, for Stripe Terminal readers driven from the server.')
                    ->canBeEnabled()
                    ->children()
                        ->scalarNode('name')->info('The adapter name the terminals of the till give.')->cannotBeEmpty()->defaultValue('stripe')->end()
                        ->arrayNode('payment_method_types')->info('The card-present types the readers take: "card_present", and "interac_present" in Canada.')->scalarPrototype()->cannotBeEmpty()->end()->defaultValue(['card_present'])->end()
                        ->arrayNode('webhook_secrets')->info('The signing secrets of its webhook endpoint, the next one too while it is rolled; an empty or null one is left out.')->scalarPrototype()->end()->end()
                    ->end()
                ->end()
            ->end();
    }

    /**
     * @param array<array-key, mixed> $config the configuration, processed by the tree above
     */
    #[Override]
    public function loadExtension(array $config, ContainerConfigurator $container, ContainerBuilder $builder): void
    {
        if (true !== $config['enabled']) {
            return;
        }

        /** @var Config $config */
        StripeServices::register($builder, $config);
    }
}
