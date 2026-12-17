<?php

declare(strict_types=1);

namespace Phil\CommercePaypalBundle;

use Override;
use Phil\CommercePaypalBundle\Infrastructure\DependencyInjection\PayPalServices;
use Phil\CommercePaypalBundle\Infrastructure\PayPal\PayPalEnvironment;
use Symfony\Component\Config\Definition\Configurator\DefinitionConfigurator;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Kernel\AbstractBundle;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;

/**
 * PayPal for phil/commerce-bundle: a payment gateway for the payments made online, by an order of PayPal's Orders API
 * v2 the buyer approves on PayPal's pages, captured at once or later, refunded, on PayPal's REST API through
 * phil/safe-http, with webhooks PayPal verifies.
 *
 * ```yaml
 * phil_commerce_paypal:
 *     client_id: '%env(PAYPAL_CLIENT_ID)%'
 *     client_secret: '%env(PAYPAL_CLIENT_SECRET)%'
 *     webhook_id: '%env(PAYPAL_WEBHOOK_ID)%'
 *     return_url: 'https://shop.example/orders/{order}/paid'
 *     cancel_url: 'https://shop.example/orders/{order}'
 * ```
 *
 * @phpstan-import-type Config from PayPalServices
 */
final class PhilCommercePaypalBundle extends AbstractBundle
{
    #[Override]
    protected string $extensionAlias = PayPalServices::ALIAS;

    #[Override]
    public function configure(DefinitionConfigurator $definition): void
    {
        $definition->rootNode()
            ->children()
                ->booleanNode('enabled')->info("Registers the bundle's services.")->defaultTrue()->end()
                ->scalarNode('client_id')->info('The client id of the REST app at PayPal, from Symfony secrets: "%env(PAYPAL_CLIENT_ID)%".')->isRequired()->cannotBeEmpty()->end()
                ->scalarNode('client_secret')->info('The secret of the REST app at PayPal, from Symfony secrets: "%env(PAYPAL_CLIENT_SECRET)%".')->isRequired()->cannotBeEmpty()->end()
                ->enumNode('environment')->info('"sandbox" for PayPal\'s sandbox and its made-up accounts, "live" for real money.')->values(array_map(static fn (PayPalEnvironment $environment): string => $environment->value, PayPalEnvironment::cases()))->defaultValue(PayPalEnvironment::Sandbox->value)->end()
                ->scalarNode('webhook_id')->info('The id PayPal gave the webhook created for the application, which verifies its deliveries.')->isRequired()->cannotBeEmpty()->end()
                ->arrayNode('methods')->info('The payment method names the gateway answers for, as the payments name their method.')->scalarPrototype()->cannotBeEmpty()->end()->defaultValue(['paypal'])->end()
                ->booleanNode('manual_capture')->info('Whether an approved order is only authorized, for Payments::capture() to take part or all of it later.')->defaultFalse()->end()
                ->scalarNode('return_url')->info('Where PayPal sends the buyer once they approved; "{order}" is the order number.')->isRequired()->cannotBeEmpty()->end()
                ->scalarNode('cancel_url')->info('Where PayPal sends the buyer back without paying; "{order}" is the order number.')->isRequired()->cannotBeEmpty()->end()
                ->scalarNode('description')->info('What PayPal\'s page says the buyer pays for; "{order}" is the order number.')->cannotBeEmpty()->defaultValue('Order {order}')->end()
                ->scalarNode('brand_name')->info("The name of the shop PayPal's page shows; the PayPal account's own by default.")->defaultNull()->end()
                ->scalarNode('http_client')->info('The HTTP client PayPal is called with, wrapped by phil/safe-http; its own by default.')->defaultNull()->end()
                ->scalarNode('clock')->info('The PSR-20 clock that ages the access token.')->cannotBeEmpty()->defaultValue('clock')->end()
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
        PayPalServices::register($builder, $config);
    }
}
