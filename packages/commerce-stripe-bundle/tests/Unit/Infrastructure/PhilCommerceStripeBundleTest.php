<?php

declare(strict_types=1);

namespace Phil\CommerceStripeBundle\Tests\Unit\Infrastructure;

use LogicException;
use Phil\CommerceStripeBundle\Infrastructure\DependencyInjection\StripeServices;
use Phil\CommerceStripeBundle\Infrastructure\Payment\CheckoutPages;
use Phil\CommerceStripeBundle\Infrastructure\Payment\StripePaymentGateway;
use Phil\CommerceStripeBundle\Infrastructure\Payment\StripeSavedMethods;
use Phil\CommerceStripeBundle\Infrastructure\Stripe\StripeApi;
use Phil\CommerceStripeBundle\Infrastructure\Stripe\StripeNotifications;
use Phil\CommerceStripeBundle\Infrastructure\Stripe\WebhookSignature;
use Phil\CommerceStripeBundle\Infrastructure\Terminal\StripeTerminal;
use Phil\CommerceStripeBundle\PhilCommerceStripeBundle;
use Phil\CommerceStripeBundle\Tests\Fixture\FakeStripe;
use Phil\SafeHttp\SafeHttpClient;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\Config\Definition\Exception\InvalidConfigurationException;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Definition;
use Symfony\Component\DependencyInjection\Extension\ExtensionInterface;
use Symfony\Component\DependencyInjection\Reference;
use Symfony\Component\HttpClient\MockHttpClient;

#[CoversClass(PhilCommerceStripeBundle::class)]
#[CoversClass(StripeServices::class)]
final class PhilCommerceStripeBundleTest extends TestCase
{
    public function testTheAlias(): void
    {
        self::assertSame('phil_commerce_stripe', $this->extension()->getAlias());
    }

    public function testTheOnlineGatewayByDefault(): void
    {
        $container = $this->load(['secret_key' => FakeStripe::SECRET_KEY, 'online' => ['webhook_secrets' => [FakeStripe::WEBHOOK_SECRET]]]);

        self::assertTrue($container->hasDefinition(StripePaymentGateway::class));
        self::assertFalse($container->hasDefinition(StripeTerminal::class));
        self::assertSame([[]], $container->getDefinition(StripePaymentGateway::class)->getTag('phil_commerce.payment_gateway'));
        self::assertSame(StripeApi::class, $this->id($container->getDefinition(StripeSavedMethods::class)->getArgument(0)));
        self::assertSame([['method' => 'reset']], $container->getDefinition(StripeServices::HTTP)->getTag('kernel.reset'));
        self::assertSame([['channel' => 'payment']], $container->getDefinition(StripeApi::class)->getTag('monolog.logger'));

        $api = $container->getDefinition(StripeApi::class);
        self::assertSame(FakeStripe::SECRET_KEY, $api->getArgument(1));
        self::assertSame(StripeApi::DEFAULT_VERSION, $api->getArgument(2));
        self::assertSame('logger', $this->id($api->getArgument(3)));

        $http = $container->getDefinition(StripeServices::HTTP);
        self::assertNull($http->getArgument(0));
        $limits = $http->getArgument(1);
        self::assertInstanceOf(Definition::class, $limits);
        self::assertSame([StripeApi::class, 'limits'], $limits->getFactory());

        $gateway = $container->getDefinition(StripePaymentGateway::class);
        self::assertSame(['card'], $gateway->getArgument(2));
        self::assertNull($gateway->getArgument(3));
        self::assertFalse($gateway->getArgument(4));

        $notifications = $gateway->getArgument(1);
        self::assertInstanceOf(Definition::class, $notifications);
        self::assertSame(StripeNotifications::class, $notifications->getClass());
        $signature = $notifications->getArgument(0);
        self::assertInstanceOf(Definition::class, $signature);
        self::assertSame([[FakeStripe::WEBHOOK_SECRET], 'clock', 300], [$signature->getArgument(0), $this->id($signature->getArgument(1)), $signature->getArgument(2)]);
    }

    public function testTheWholeConfiguration(): void
    {
        $container = $this->load([
            'secret_key' => FakeStripe::SECRET_KEY,
            'api_version' => '2025-09-30.clover',
            'webhook_tolerance' => 120,
            'http_client' => 'my.http_client',
            'clock' => 'my.clock',
            'online' => [
                'methods' => ['card', 'link'],
                'webhook_secrets' => [FakeStripe::WEBHOOK_SECRET, FakeStripe::NEXT_SECRET],
                'checkout' => ['success_url' => 'https://shop.example/paid', 'cancel_url' => 'https://shop.example/cart', 'product_name' => 'Commande {order}'],
            ],
            'terminal' => ['name' => 'stripe_front', 'payment_method_types' => ['card_present', 'interac_present'], 'webhook_secrets' => [FakeStripe::NEXT_SECRET]],
        ]);

        self::assertSame('2025-09-30.clover', $container->getDefinition(StripeApi::class)->getArgument(2));
        self::assertSame('my.http_client', $this->id($container->getDefinition(StripeServices::HTTP)->getArgument(0)));

        $gateway = $container->getDefinition(StripePaymentGateway::class);
        self::assertSame(['card', 'link'], $gateway->getArgument(2));
        $pages = $gateway->getArgument(3);
        self::assertInstanceOf(Definition::class, $pages);
        self::assertSame(CheckoutPages::class, $pages->getClass());
        self::assertSame(['https://shop.example/paid', 'https://shop.example/cart', 'Commande {order}'], $pages->getArguments());
        self::assertFalse($gateway->getArgument(4));

        $terminal = $container->getDefinition(StripeTerminal::class);
        self::assertSame([[]], $terminal->getTag('phil_commerce_pos.payment_terminal'));
        self::assertSame('stripe_front', $terminal->getArgument(2));
        self::assertSame(['card_present', 'interac_present'], $terminal->getArgument(3));
        $signature = $this->definition($this->definition($terminal->getArgument(1))->getArgument(0));
        self::assertSame([[FakeStripe::NEXT_SECRET], 'my.clock', 120], [$signature->getArgument(0), $this->id($signature->getArgument(1)), $signature->getArgument(2)]);
        self::assertSame(StripeApi::class, $this->id($terminal->getArgument(0)));
        self::assertSame(StripeApi::class, $this->id($this->definition($terminal->getArgument(1))->getArgument(1)));
    }

    public function testTheServicesBuild(): void
    {
        $container = $this->load([
            'secret_key' => FakeStripe::SECRET_KEY,
            'http_client' => 'test.http_client',
            'online' => ['webhook_secrets' => [FakeStripe::WEBHOOK_SECRET, '']],
            'terminal' => ['webhook_secrets' => [FakeStripe::WEBHOOK_SECRET]],
        ]);
        $container->set('test.http_client', new MockHttpClient());
        $container->set('clock', new MockClock('@'.FakeStripe::NOW));
        $container->getDefinition(StripePaymentGateway::class)->setPublic(true);
        $container->getDefinition(StripeTerminal::class)->setPublic(true);
        $container->getDefinition(StripeServices::HTTP)->setPublic(true);
        $container->compile(true);

        self::assertInstanceOf(StripePaymentGateway::class, $container->get(StripePaymentGateway::class));
        self::assertInstanceOf(StripeTerminal::class, $container->get(StripeTerminal::class));
        self::assertInstanceOf(SafeHttpClient::class, $container->get(StripeServices::HTTP));
    }

    public function testNothingWhenDisabled(): void
    {
        $container = $this->load(['enabled' => false, 'secret_key' => FakeStripe::SECRET_KEY]);

        self::assertFalse($container->hasDefinition(StripeApi::class));
    }

    public function testTheOnlineGatewayCanBeLeftOut(): void
    {
        $container = $this->load(['secret_key' => FakeStripe::SECRET_KEY, 'online' => ['enabled' => false], 'terminal' => ['webhook_secrets' => [FakeStripe::WEBHOOK_SECRET]]]);

        self::assertTrue($container->hasDefinition(StripeApi::class));
        self::assertFalse($container->hasDefinition(StripePaymentGateway::class));
        self::assertFalse($container->hasDefinition(StripeSavedMethods::class));
        self::assertTrue($container->hasDefinition(StripeTerminal::class));
    }

    public function testACheckoutWithoutItsPages(): void
    {
        $this->expectException(LogicException::class);
        $this->expectExceptionMessageIsOrContains('A hosted Stripe Checkout needs "online.checkout.success_url" and "online.checkout.cancel_url".');

        $this->load(['secret_key' => FakeStripe::SECRET_KEY, 'online' => ['checkout' => ['success_url' => 'https://shop.example/paid']]]);
    }

    public function testAManualCapture(): void
    {
        $container = $this->load(['secret_key' => FakeStripe::SECRET_KEY, 'online' => ['manual_capture' => true]]);

        self::assertTrue($container->getDefinition(StripePaymentGateway::class)->getArgument(4));
        self::assertNull($container->getDefinition(StripePaymentGateway::class)->getArgument(3));
    }

    public function testAManualCaptureIsNotForACheckout(): void
    {
        $this->expectException(LogicException::class);
        $this->expectExceptionMessageIsOrContains('A hosted Stripe Checkout captures at once: "online.manual_capture" is for a PaymentIntent.');

        $this->load(['secret_key' => FakeStripe::SECRET_KEY, 'online' => ['manual_capture' => true, 'checkout' => ['success_url' => 'https://shop.example/paid', 'cancel_url' => 'https://shop.example/cart']]]);
    }

    public function testACheckoutWithoutItsSuccessPage(): void
    {
        $this->expectException(LogicException::class);

        $this->load(['secret_key' => FakeStripe::SECRET_KEY, 'online' => ['checkout' => ['cancel_url' => 'https://shop.example/cart']]]);
    }

    public function testTheSecretKeyIsRequired(): void
    {
        $this->expectException(InvalidConfigurationException::class);

        $this->load([]);
    }

    public function testATolerancePastAnHour(): void
    {
        $this->expectException(InvalidConfigurationException::class);

        $this->load(['secret_key' => FakeStripe::SECRET_KEY, 'webhook_tolerance' => 3601]);
    }

    public function testANoToleranceIsRefused(): void
    {
        $this->expectException(InvalidConfigurationException::class);

        $this->load(['secret_key' => FakeStripe::SECRET_KEY, 'webhook_tolerance' => 0]);
    }

    public function testTheBoundsOfTheTolerance(): void
    {
        foreach ([1, 3600] as $tolerance) {
            $container = $this->load(['secret_key' => FakeStripe::SECRET_KEY, 'webhook_tolerance' => $tolerance]);

            self::assertSame($tolerance, $this->definition($this->definition($container->getDefinition(StripePaymentGateway::class)->getArgument(1))->getArgument(0))->getArgument(2));
        }
    }

    public function testTheDefaults(): void
    {
        $container = $this->load(['secret_key' => FakeStripe::SECRET_KEY, 'terminal' => true]);

        self::assertSame(300, $this->definition($this->definition($container->getDefinition(StripePaymentGateway::class)->getArgument(1))->getArgument(0))->getArgument(2));
        self::assertSame('stripe', $container->getDefinition(StripeTerminal::class)->getArgument(2));
        self::assertSame(['card_present'], $container->getDefinition(StripeTerminal::class)->getArgument(3));
        self::assertSame(WebhookSignature::DEFAULT_TOLERANCE, 300);
    }

    private function definition(mixed $argument): Definition
    {
        self::assertInstanceOf(Definition::class, $argument);

        return $argument;
    }

    private function id(mixed $argument): string
    {
        self::assertInstanceOf(Reference::class, $argument);

        return (string) $argument;
    }

    /**
     * @param array<string, mixed> $config
     */
    private function load(array $config): ContainerBuilder
    {
        $container = new ContainerBuilder();
        $this->extension()->load([$config], $container);

        return $container;
    }

    private function extension(): ExtensionInterface
    {
        $extension = new PhilCommerceStripeBundle()->getContainerExtension();
        self::assertInstanceOf(ExtensionInterface::class, $extension);

        return $extension;
    }
}
