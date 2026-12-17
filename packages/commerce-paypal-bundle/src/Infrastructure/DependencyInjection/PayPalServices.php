<?php

declare(strict_types=1);

namespace Phil\CommercePaypalBundle\Infrastructure\DependencyInjection;

use Phil\CommercePaypalBundle\Infrastructure\Payment\PayPalPaymentGateway;
use Phil\CommercePaypalBundle\Infrastructure\Payment\ReturnPages;
use Phil\CommercePaypalBundle\Infrastructure\PayPal\PayPalApi;
use Phil\CommercePaypalBundle\Infrastructure\PayPal\PayPalEnvironment;
use Phil\CommercePaypalBundle\Infrastructure\PayPal\WebhookVerification;
use Phil\SafeHttp\Limits;
use Phil\SafeHttp\SafeHttpClient;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\DependencyInjection\Definition;
use Symfony\Component\DependencyInjection\Reference;

/**
 * The services of the bundle, from its processed configuration.
 *
 * @phpstan-type Config array{client_id: string, client_secret: string, environment: string, webhook_id: string, methods: list<string>, manual_capture: bool, return_url: string, cancel_url: string, description: string, brand_name: ?string, http_client: ?string, clock: string}
 */
final readonly class PayPalServices
{
    public const string ALIAS = 'phil_commerce_paypal';

    public const string GATEWAY_TAG = 'phil_commerce.payment_gateway';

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
                new Definition(Limits::class)->setFactory([PayPalApi::class, 'limits']),
            ])
            ->addTag('kernel.reset', ['method' => 'reset']);

        $container->register(PayPalApi::class, PayPalApi::class)->setArguments([
            new Reference(self::HTTP),
            PayPalEnvironment::from($config['environment']),
            $config['client_id'],
            $config['client_secret'],
            new Reference($config['clock']),
            new Reference('logger', ContainerInterface::IGNORE_ON_INVALID_REFERENCE),
        ])->addTag('monolog.logger', ['channel' => 'payment']);

        $container->register(PayPalPaymentGateway::class, PayPalPaymentGateway::class)
            ->setArguments([
                new Reference(PayPalApi::class),
                new Definition(WebhookVerification::class, [new Reference(PayPalApi::class), $config['webhook_id']]),
                new Definition(ReturnPages::class, [$config['return_url'], $config['cancel_url'], $config['description'], $config['brand_name']]),
                $config['methods'],
                $config['manual_capture'],
            ])
            ->addTag(self::GATEWAY_TAG);
    }
}
