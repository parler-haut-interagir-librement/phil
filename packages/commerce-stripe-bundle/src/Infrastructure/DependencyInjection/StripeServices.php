<?php

declare(strict_types=1);

namespace Phil\CommerceStripeBundle\Infrastructure\DependencyInjection;

use LogicException;
use Phil\CommercePosBundle\Application\Contract\PaymentTerminal;
use Phil\CommerceStripeBundle\Infrastructure\Payment\CheckoutPages;
use Phil\CommerceStripeBundle\Infrastructure\Payment\StripePaymentGateway;
use Phil\CommerceStripeBundle\Infrastructure\Payment\StripeSavedMethods;
use Phil\CommerceStripeBundle\Infrastructure\Stripe\StripeApi;
use Phil\CommerceStripeBundle\Infrastructure\Stripe\StripeNotifications;
use Phil\CommerceStripeBundle\Infrastructure\Stripe\WebhookSignature;
use Phil\CommerceStripeBundle\Infrastructure\Terminal\StripeTerminal;
use Phil\SafeHttp\Limits;
use Phil\SafeHttp\SafeHttpClient;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\DependencyInjection\Definition;
use Symfony\Component\DependencyInjection\Reference;

/**
 * The services of the bundle, from its processed configuration.
 *
 * @phpstan-type Checkout array{enabled: bool, success_url: ?string, cancel_url: ?string, product_name: string}
 * @phpstan-type Online array{enabled: bool, methods: list<string>, webhook_secrets: list<?string>, manual_capture: bool, checkout: Checkout}
 * @phpstan-type Terminal array{enabled: bool, name: string, payment_method_types: list<string>, webhook_secrets: list<?string>}
 * @phpstan-type Config array{secret_key: string, api_version: string, webhook_tolerance: int, http_client: ?string, clock: string, online: Online, terminal: Terminal}
 */
final readonly class StripeServices
{
    public const string ALIAS = 'phil_commerce_stripe';

    public const string GATEWAY_TAG = 'phil_commerce.payment_gateway';

    public const string TERMINAL_TAG = 'phil_commerce_pos.payment_terminal';

    public const string HTTP = self::ALIAS.'.http';

    private function __construct()
    {
    }

    /**
     * @param Config $config
     */
    public static function register(ContainerBuilder $container, array $config): void
    {
        $container->register(self::HTTP, SafeHttpClient::class)
            ->setArguments([
                null === $config['http_client'] ? null : new Reference($config['http_client']),
                new Definition(Limits::class)->setFactory([StripeApi::class, 'limits']),
            ])
            ->addTag('kernel.reset', ['method' => 'reset']);

        $container->register(StripeApi::class, StripeApi::class)->setArguments([
            new Reference(self::HTTP),
            $config['secret_key'],
            $config['api_version'],
            new Reference('logger', ContainerInterface::IGNORE_ON_INVALID_REFERENCE),
        ])->addTag('monolog.logger', ['channel' => 'payment']);

        if ($config['online']['enabled']) {
            self::online($container, $config);
        }

        if ($config['terminal']['enabled']) {
            self::terminal($container, $config);
        }
    }

    /**
     * @param Config $config
     */
    private static function online(ContainerBuilder $container, array $config): void
    {
        $checkout = $config['online']['checkout'];
        $pages = null;

        if ($checkout['enabled']) {
            if (null === $checkout['success_url'] || null === $checkout['cancel_url']) {
                throw new LogicException('A hosted Stripe Checkout needs "online.checkout.success_url" and "online.checkout.cancel_url".');
            }

            if ($config['online']['manual_capture']) {
                throw new LogicException('A hosted Stripe Checkout captures at once: "online.manual_capture" is for a PaymentIntent.');
            }

            $pages = new Definition(CheckoutPages::class, [$checkout['success_url'], $checkout['cancel_url'], $checkout['product_name']]);
        }

        $container->register(StripePaymentGateway::class, StripePaymentGateway::class)
            ->setArguments([
                new Reference(StripeApi::class),
                self::notifications($config, $config['online']['webhook_secrets']),
                $config['online']['methods'],
                $pages,
                $config['online']['manual_capture'],
            ])
            ->addTag(self::GATEWAY_TAG);

        $container->register(StripeSavedMethods::class, StripeSavedMethods::class)
            ->setArguments([new Reference(StripeApi::class)]);
    }

    /**
     * @param Config $config
     */
    private static function terminal(ContainerBuilder $container, array $config): void
    {
        if (!interface_exists(PaymentTerminal::class)) {
            throw new LogicException('Stripe Terminal readers are driven for phil/commerce-pos-bundle: composer require phil/commerce-pos-bundle.');
        }

        $container->register(StripeTerminal::class, StripeTerminal::class)
            ->setArguments([
                new Reference(StripeApi::class),
                self::notifications($config, $config['terminal']['webhook_secrets']),
                $config['terminal']['name'],
                $config['terminal']['payment_method_types'],
            ])
            ->addTag(self::TERMINAL_TAG);
    }

    /**
     * @param Config        $config
     * @param list<?string> $secrets
     */
    private static function notifications(array $config, array $secrets): Definition
    {
        $signature = new Definition(WebhookSignature::class, [$secrets, new Reference($config['clock']), $config['webhook_tolerance']]);

        return new Definition(StripeNotifications::class, [$signature, new Reference(StripeApi::class)]);
    }
}
