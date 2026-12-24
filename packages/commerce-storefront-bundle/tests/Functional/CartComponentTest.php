<?php

declare(strict_types=1);

namespace Phil\CommerceStorefrontBundle\Tests\Functional;

use Phil\CommerceBundle\Domain\Model\Order;
use Phil\CommerceStorefrontBundle\Domain\Model\Cart;
use Phil\CommerceStorefrontBundle\Infrastructure\Twig\Components\CartComponent;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\DomCrawler\Crawler;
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

        $component->set('quantities', [$this->key('DICE') => '3', $this->key('MAP') => 2])->call('save', ['token' => 'csrf-token']);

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

        $component->call('remove', ['line' => 'product:DICE', 'token' => 'csrf-token']);
        self::assertSame([1], $this->quantities());

        $component->set('quantities', [$this->key('MAP') => '0'])->call('save', ['token' => 'csrf-token']);
        self::assertSame([], $this->quantities());
        self::assertStringContainsString('Your cart is empty.', (string) $component->render());
    }

    public function testAQuantityOutOfBoundsIsRefused(): void
    {
        $this->addToCart('DICE');
        $this->addToCart('MAP');
        $component = $this->createLiveComponent('PhilStorefrontCart', [], $this->client);

        $component->set('quantities', [$this->key('DICE') => '11', $this->key('MAP') => 'x'])->call('save', ['token' => 'csrf-token']);

        self::assertSame([1, 1], $this->quantities());
        self::assertStringContainsString('The cart could not be changed.', (string) $component->render());
    }

    public function testTwoTabsThatRemoveTheSameLineLeaveTheOthers(): void
    {
        $this->addToCart('DICE');
        $this->addToCart('MAP');
        [$props, $args] = $this->tab('product:DICE');

        $this->liveRequest('PhilStorefrontCart/remove', ['props' => $props, 'args' => $args]);
        self::assertSelectorTextContains('[role=status]', 'The cart is updated.');
        $this->liveRequest('PhilStorefrontCart/remove', ['props' => $props, 'args' => $args]);

        self::assertSelectorTextContains('[role=status]', 'The cart changed in another page.');
        self::assertSame(['product:MAP' => 1], $this->lines());
    }

    public function testTheQuantitiesOfATabGoToNoOtherLineOnceOneLeftTheCart(): void
    {
        $this->addToCart('DICE');
        $this->addToCart('MAP');
        [$props, $args, $models] = $this->tab('product:DICE');
        self::assertCount(2, $models);
        $this->liveRequest('PhilStorefrontCart/remove', ['props' => $props, 'args' => $args]);

        $this->liveRequest('PhilStorefrontCart/save', ['props' => $props, 'updated' => [$models[0] => '5'], 'args' => ['token' => 'csrf-token']]);

        self::assertSelectorTextContains('[role=status]', 'The cart changed in another page.');
        self::assertSame(['product:MAP' => 1], $this->lines());

        [$props, , $models] = $this->shown('product:MAP');
        $this->liveRequest('PhilStorefrontCart/save', ['props' => $props, 'updated' => [$models[0] => '4'], 'args' => ['token' => 'csrf-token']]);
        self::assertSame(['product:MAP' => 4], $this->lines(), 'The tab shows the cart as it is now, and goes on.');
    }

    public function testALineAddedInAnotherTabKeepsItsQuantity(): void
    {
        $this->addToCart('DICE');
        [$props, , $models] = $this->tab('product:DICE');
        $this->addToCart('MAP', 2);

        $this->liveRequest('PhilStorefrontCart/save', ['props' => $props, 'updated' => [$models[0] => '3'], 'args' => ['token' => 'csrf-token']]);

        self::assertSame(['product:DICE' => 3, 'product:MAP' => 2], $this->lines());
    }

    public function testAChangeWithoutTheTokenIsRefused(): void
    {
        $this->addToCart('DICE');
        $this->client->setServerParameter('HTTP_SEC_FETCH_SITE', 'cross-site');
        $component = $this->createLiveComponent('PhilStorefrontCart', [], $this->client);

        $component->set('quantities', [$this->key('DICE') => '5'])->call('save', ['token' => 'forged']);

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

        $this->liveRequest('PhilStorefrontCart/remove', ['props' => $props, 'args' => ['line' => ['product:DICE'], 'token' => 'csrf-token']]);

        $response = $this->client->getResponse();
        self::assertTrue($response->isClientError(), (string) $response->getStatusCode());
        self::assertCount(0, $this->client->getCrawler()->filter('[data-live-name-value]'));
        self::assertSame([1], $this->quantities());
    }

    public function testTheLiveUrlKeepsTheCartOutOfTheAddressBar(): void
    {
        $this->addToCart('DICE');
        $props = $this->props();

        $this->liveRequest('PhilStorefrontCart/save', ['props' => $props, 'updated' => ['quantities' => [$this->key('DICE') => '4']], 'args' => ['token' => 'csrf-token']], ['HTTP_X_LIVE_URL' => '/cart?page=2']);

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
     * What a tab opened now keeps, and sends whatever another tab does meanwhile.
     *
     * @return array{array<string, mixed>, array<string, string>, list<string>}
     */
    private function tab(string $line): array
    {
        $this->createLiveComponent('PhilStorefrontCart', [], $this->client)->render();

        return $this->shown($line);
    }

    /**
     * The props of the component drawn last, the arguments of the button that removes a line, and the prop each
     * quantity is bound to, as the Stimulus controller reads them from the page.
     *
     * @return array{array<string, mixed>, array<string, string>, list<string>}
     */
    private function shown(string $line): array
    {
        $page = $this->client->getCrawler();
        $props = json_decode((string) $page->filter('[data-live-props-value]')->attr('data-live-props-value'), true, flags: \JSON_THROW_ON_ERROR);
        self::assertIsArray($props);
        $button = $page->filter(\sprintf('button[name=remove][value="%s"]', $line));
        $args = [];

        foreach ($button->getNode(0)->attributes ?? [] as $attribute) {
            if (1 === preg_match('/^data-live-(\w+)-param$/D', $attribute->nodeName, $match) && 'action' !== $match[1]) {
                $args[$match[1]] = $attribute->nodeValue ?? '';
            }
        }

        $models = $page->filter('input[data-model]')->each(static fn (Crawler $input): string => str_replace(['norender|', '[', ']'], ['', '.', ''], (string) $input->attr('data-model')));

        /** @var array<string, mixed> $props */
        return [$props, $args, $models];
    }

    private function key(string $sku): string
    {
        return 'l'.substr(hash('sha256', 'product:'.$sku), 0, 32);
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
        return array_values($this->lines());
    }

    /**
     * @return array<string, int> the quantities by the value of their line's reference
     */
    private function lines(): array
    {
        $this->entityManager()->clear();
        $cart = $this->entityManager()->find(Cart::class, hash('sha256', (string) $this->client->getCookieJar()->get('phil_cart')?->getValue()));
        self::assertInstanceOf(Cart::class, $cart);
        $order = $this->entityManager()->find(Order::class, $cart->orderNumber);
        self::assertInstanceOf(Order::class, $order);

        $lines = [];

        foreach ($order->lines() as $line) {
            $lines[$line->reference->value()] = $line->quantity;
        }

        return $lines;
    }
}
