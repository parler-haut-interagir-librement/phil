<?php

declare(strict_types=1);

namespace Phil\CommercePaypalBundle\Tests\Unit\Infrastructure;

use Phil\CommercePaypalBundle\Infrastructure\DependencyInjection\PayPalServices;
use Phil\CommercePaypalBundle\Infrastructure\Payment\PayPalPaymentGateway;
use Phil\CommercePaypalBundle\Infrastructure\Payment\ReturnPages;
use Phil\CommercePaypalBundle\Infrastructure\PayPal\PayPalApi;
use Phil\CommercePaypalBundle\Infrastructure\PayPal\PayPalEnvironment;
use Phil\CommercePaypalBundle\Infrastructure\PayPal\WebhookVerification;
use Phil\CommercePaypalBundle\PhilCommercePaypalBundle;
use Phil\CommercePaypalBundle\Tests\Fixture\FakePayPal;
use Phil\SafeHttp\SafeHttpClient;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\Config\Definition\Exception\InvalidConfigurationException;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Definition;
use Symfony\Component\DependencyInjection\Extension\ExtensionInterface;
use Symfony\Component\DependencyInjection\Reference;
use Symfony\Component\HttpClient\MockHttpClient;

#[CoversClass(PhilCommercePaypalBundle::class)]
#[CoversClass(PayPalServices::class)]
final class PhilCommercePaypalBundleTest extends TestCase
{
    private const array REQUIRED = [
        'client_id' => FakePayPal::CLIENT_ID,
        'client_secret' => FakePayPal::CLIENT_SECRET,
        'webhook_id' => FakePayPal::WEBHOOK_ID,
        'return_url' => 'https://shop.example/orders/{order}/paid',
        'cancel_url' => 'https://shop.example/orders/{order}',
    ];

    public function testTheAlias(): void
    {
        self::assertSame('phil_commerce_paypal', $this->extension()->getAlias());
    }

    public function testTheGatewayWithItsDefaults(): void
    {
        $container = $this->load(self::REQUIRED);

        self::assertSame([['method' => 'reset']], $container->getDefinition(PayPalServices::HTTP)->getTag('kernel.reset'));
        self::assertSame([['channel' => 'payment']], $container->getDefinition(PayPalApi::class)->getTag('monolog.logger'));

        $http = $container->getDefinition(PayPalServices::HTTP);
        self::assertNull($http->getArgument(0));
        self::assertSame([PayPalApi::class, 'limits'], $this->definition($http->getArgument(1))->getFactory());

        $api = $container->getDefinition(PayPalApi::class);
        self::assertSame(PayPalServices::HTTP, $this->id($api->getArgument(0)));
        self::assertSame(PayPalEnvironment::Sandbox, $api->getArgument(1));
        self::assertSame([FakePayPal::CLIENT_ID, FakePayPal::CLIENT_SECRET], [$api->getArgument(2), $api->getArgument(3)]);
        self::assertSame('clock', $this->id($api->getArgument(4)));
        self::assertSame('logger', $this->id($api->getArgument(5)));

        $gateway = $container->getDefinition(PayPalPaymentGateway::class);
        self::assertSame([[]], $gateway->getTag('phil_commerce.payment_gateway'));
        self::assertSame(PayPalApi::class, $this->id($gateway->getArgument(0)));
        $verification = $this->definition($gateway->getArgument(1));
        self::assertSame(WebhookVerification::class, $verification->getClass());
        self::assertSame([PayPalApi::class, FakePayPal::WEBHOOK_ID], [$this->id($verification->getArgument(0)), $verification->getArgument(1)]);
        $pages = $this->definition($gateway->getArgument(2));
        self::assertSame(ReturnPages::class, $pages->getClass());
        self::assertSame(['https://shop.example/orders/{order}/paid', 'https://shop.example/orders/{order}', 'Order {order}', null], $pages->getArguments());
        self::assertSame(['paypal'], $gateway->getArgument(3));
        self::assertFalse($gateway->getArgument(4));
    }

    public function testTheWholeConfiguration(): void
    {
        $container = $this->load([
            ...self::REQUIRED,
            'environment' => 'live',
            'methods' => ['paypal', 'venmo'],
            'manual_capture' => true,
            'description' => 'Commande {order}',
            'brand_name' => 'Boutique',
            'http_client' => 'my.http_client',
            'clock' => 'my.clock',
        ]);

        self::assertSame('my.http_client', $this->id($container->getDefinition(PayPalServices::HTTP)->getArgument(0)));
        self::assertSame(PayPalEnvironment::Live, $container->getDefinition(PayPalApi::class)->getArgument(1));
        self::assertSame('my.clock', $this->id($container->getDefinition(PayPalApi::class)->getArgument(4)));
        $gateway = $container->getDefinition(PayPalPaymentGateway::class);
        self::assertSame(['Commande {order}', 'Boutique'], \array_slice($this->definition($gateway->getArgument(2))->getArguments(), 2));
        self::assertSame(['paypal', 'venmo'], $gateway->getArgument(3));
        self::assertTrue($gateway->getArgument(4));
    }

    public function testTheServicesBuild(): void
    {
        $container = $this->load([...self::REQUIRED, 'http_client' => 'test.http_client']);
        $container->set('test.http_client', new MockHttpClient());
        $container->set('clock', new MockClock('@'.FakePayPal::NOW));
        $container->getDefinition(PayPalPaymentGateway::class)->setPublic(true);
        $container->getDefinition(PayPalServices::HTTP)->setPublic(true);
        $container->compile(true);

        self::assertInstanceOf(PayPalPaymentGateway::class, $container->get(PayPalPaymentGateway::class));
        self::assertInstanceOf(SafeHttpClient::class, $container->get(PayPalServices::HTTP));
    }

    public function testNothingWhenDisabled(): void
    {
        $container = $this->load(['enabled' => false, ...self::REQUIRED]);

        self::assertFalse($container->hasDefinition(PayPalApi::class));
        self::assertFalse($container->hasDefinition(PayPalServices::HTTP));
    }

    /**
     * @return iterable<string, array{array<string, mixed>}>
     */
    public static function invalidConfigurations(): iterable
    {
        foreach (array_keys(self::REQUIRED) as $key) {
            $config = self::REQUIRED;
            unset($config[$key]);

            yield 'no '.$key => [$config];
            yield 'an empty '.$key => [[...self::REQUIRED, $key => '']];
        }

        yield 'another environment' => [[...self::REQUIRED, 'environment' => 'production']];
        yield 'an empty description' => [[...self::REQUIRED, 'description' => '']];
        yield 'an empty method' => [[...self::REQUIRED, 'methods' => ['']]];
        yield 'an empty clock' => [[...self::REQUIRED, 'clock' => '']];
    }

    /**
     * @param array<string, mixed> $config
     */
    #[DataProvider('invalidConfigurations')]
    public function testAnInvalidConfigurationIsRefused(array $config): void
    {
        $this->expectException(InvalidConfigurationException::class);

        $this->load($config);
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
        $extension = new PhilCommercePaypalBundle()->getContainerExtension();
        self::assertInstanceOf(ExtensionInterface::class, $extension);

        return $extension;
    }
}
