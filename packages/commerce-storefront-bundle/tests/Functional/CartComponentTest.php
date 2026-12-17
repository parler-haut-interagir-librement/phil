<?php

declare(strict_types=1);

namespace Phil\CommerceStorefrontBundle\Tests\Functional;

use Phil\CommerceBundle\Domain\Model\Order;
use Phil\CommerceBundle\Domain\ValueObject\OrderLine;
use Phil\CommerceStorefrontBundle\Domain\Model\Cart;
use Phil\CommerceStorefrontBundle\Infrastructure\Twig\Components\CartComponent;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\UX\LiveComponent\Test\InteractsWithLiveComponents;

/**
 * The cart's Live Component: the quantities typed saved without a reload, a line taken out, and a change refused
 * without the CSRF token — the cart always the one of the request's cookie; served by its name only, never by its
 * class, by POST only, a malformed request answered 400 and not 500, nothing rendered for an action refused before
 * it runs, and the cart kept out of the address bar.
 */
#[CoversClass(CartComponent::class)]
final class CartComponentTest extends StorefrontTestCase
{
    use InteractsWithLiveComponents;

    public function testTheQuantitiesTypedAreSaved(): void
    {
        $this->addToCart('DICE');
        $this->addToCart('MAP');
        $component = $this->createLiveComponent('PhilStorefrontCart', [], $this->client);

        $component->set('quantities', [0 => '3', 1 => 2])->call('save', ['token' => 'csrf-token']);

        self::assertSame([3, 2], $this->quantities());
        $html = (string) $component->render();
        self::assertStringContainsString('The cart is updated.', $html);
        self::assertStringContainsString('value="3"', $html);
    }

    public function testAQuantityOfZeroOrALineRemovedTakesItOut(): void
    {
        $this->addToCart('DICE');
        $this->addToCart('MAP');
        $component = $this->createLiveComponent('PhilStorefrontCart', [], $this->client);

        $component->call('remove', ['index' => 0, 'token' => 'csrf-token']);
        self::assertSame([1], $this->quantities());

        $component->set('quantities', [0 => '0'])->call('save', ['token' => 'csrf-token']);
        self::assertSame([], $this->quantities());
        self::assertStringContainsString('Your cart is empty.', (string) $component->render());
    }

    public function testAQuantityOutOfBoundsIsRefused(): void
    {
        $this->addToCart('DICE');
        $component = $this->createLiveComponent('PhilStorefrontCart', [], $this->client);

        $component->set('quantities', [0 => '11', 1 => 'x'])->call('save', ['token' => 'csrf-token']);

        self::assertSame([1], $this->quantities());
        self::assertStringContainsString('The cart could not be changed.', (string) $component->render());
    }

    public function testAChangeWithoutTheTokenIsRefused(): void
    {
        $this->addToCart('DICE');
        $this->client->setServerParameter('HTTP_SEC_FETCH_SITE', 'cross-site');
        $component = $this->createLiveComponent('PhilStorefrontCart', [], $this->client);

        $component->set('quantities', [0 => '5'])->call('save', ['token' => 'forged']);

        self::assertSame([1], $this->quantities());
        self::assertStringContainsString('The page was out of date.', (string) $component->render());
    }

    public function testTheComponentIsServedByItsNameOnlyNeverByItsClass(): void
    {
        $this->addToCart('DICE');
        $props = $this->props();

        $this->liveRequest(rawurlencode(CartComponent::class), ['props' => $props]);
        self::assertResponseStatusCodeSame(404);
        self::assertCount(0, $this->client->getCrawler()->filter('[data-live-name-value]'));

        $this->liveRequest('PhilStorefrontCart', ['props' => $props]);
        self::assertResponseIsSuccessful();
        self::assertCount(1, $this->client->getCrawler()->filter('[data-live-name-value="PhilStorefrontCart"]'));
    }

    public function testAnActionRefusedBeforeItRunsRendersNothingAndChangesNothing(): void
    {
        $this->addToCart('DICE');
        $props = $this->props();

        $this->liveRequest('PhilStorefrontCart/remove', ['props' => $props, 'args' => ['index' => 'first', 'token' => 'csrf-token']]);

        $response = $this->client->getResponse();
        self::assertTrue($response->isClientError(), (string) $response->getStatusCode());
        self::assertCount(0, $this->client->getCrawler()->filter('[data-live-name-value]'));
        self::assertSame([1], $this->quantities());
    }

    public function testTheLiveUrlKeepsTheCartOutOfTheAddressBar(): void
    {
        $this->addToCart('DICE');
        $props = $this->props();

        $this->liveRequest('PhilStorefrontCart/save', ['props' => $props, 'updated' => ['quantities' => [0 => '4']], 'args' => ['token' => 'csrf-token']], ['HTTP_X_LIVE_URL' => '/cart?page=2']);

        self::assertResponseIsSuccessful();
        self::assertSame([4], $this->quantities());
        self::assertFalse($this->client->getResponse()->headers->has('X-Live-Url'), 'no prop is bound to the address: since 3.9, the page keeps its own');
    }

    public function testAMethodOtherThanPostIsRefused(): void
    {
        $this->addToCart('DICE');
        $props = $this->props();

        $this->send('GET', 'PhilStorefrontCart/save', ['props' => json_encode($props, \JSON_THROW_ON_ERROR)]);

        self::assertResponseStatusCodeSame(405);
        self::assertCount(0, $this->client->getCrawler()->filter('[data-live-name-value]'));
        self::assertSame([1], $this->quantities());
    }

    #[DataProvider('malformedBodies')]
    public function testAMalformedRequestIsABadRequest(string $data): void
    {
        $this->addToCart('DICE');

        $this->send('POST', 'PhilStorefrontCart/save', ['data' => $data]);

        self::assertResponseStatusCodeSame(400);
        self::assertCount(0, $this->client->getCrawler()->filter('[data-live-name-value]'));
        self::assertSame([1], $this->quantities());
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function malformedBodies(): iterable
    {
        yield 'not JSON' => ['{"props": '];
        yield 'props that are not a map' => ['{"props": "cart"}'];
        yield 'updates that are not a map' => ['{"props": {}, "updated": 3}'];
    }

    /**
     * The dehydrated props of a first render of the cart.
     *
     * @return array<string, mixed>
     */
    private function props(): array
    {
        $this->createLiveComponent('PhilStorefrontCart', [], $this->client)->render();
        $props = $this->client->getCrawler()->filter('[data-live-props-value]')->attr('data-live-props-value');
        self::assertIsString($props);
        $decoded = json_decode($props, true, flags: \JSON_THROW_ON_ERROR);
        self::assertIsArray($decoded);

        /** @var array<string, mixed> $decoded */
        return $decoded;
    }

    /**
     * A request as the component's Stimulus controller sends it.
     *
     * @param array<string, mixed>  $data
     * @param array<string, string> $server
     */
    private function liveRequest(string $path, array $data, array $server = []): void
    {
        $this->send('POST', $path, ['data' => json_encode($data, \JSON_THROW_ON_ERROR)], $server);
    }

    /**
     * @param array<string, string> $parameters
     * @param array<string, string> $server
     */
    private function send(string $method, string $path, array $parameters, array $server = []): void
    {
        $this->client->catchExceptions(true);
        $this->client->request($method, '/_components/'.$path, $parameters, server: [
            'HTTP_ACCEPT' => 'application/vnd.live-component+html',
            'HTTP_X_REQUESTED_WITH' => 'XMLHttpRequest',
            ...$server,
        ]);
    }

    /**
     * @return list<int>
     */
    private function quantities(): array
    {
        $this->entityManager()->clear();
        $cart = $this->entityManager()->find(Cart::class, hash('sha256', (string) $this->client->getCookieJar()->get('phil_cart')?->getValue()));
        self::assertInstanceOf(Cart::class, $cart);
        $order = $this->entityManager()->find(Order::class, $cart->orderNumber);
        self::assertInstanceOf(Order::class, $order);

        return array_map(static fn (OrderLine $line): int => $line->quantity, $order->lines());
    }
}
