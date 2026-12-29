<?php

declare(strict_types=1);

namespace Phil\CommerceBundle\Tests\Unit\Application;

use DateTimeImmutable;
use Override;
use Phil\CommerceBundle\Application\ChannelMethods;
use Phil\CommerceBundle\Application\OrderModifier;
use Phil\CommerceBundle\Application\PaymentMethods;
use Phil\CommerceBundle\Application\Payments;
use Phil\CommerceBundle\Application\Receipts;
use Phil\CommerceBundle\Domain\Exception\MethodNotOffered;
use Phil\CommerceBundle\Domain\Exception\PaymentRefused;
use Phil\CommerceBundle\Domain\Model\Channel;
use Phil\CommerceBundle\Domain\Model\Order;
use Phil\CommerceBundle\Domain\Payment\GatewayCapability;
use Phil\CommerceBundle\Domain\Repository\ChannelRepository;
use Phil\CommerceBundle\Domain\ValueObject\CartIssue;
use Phil\CommerceBundle\Domain\ValueObject\GatewayCapabilities;
use Phil\CommerceBundle\Domain\ValueObject\Issuer;
use Phil\CommerceBundle\Domain\ValueObject\SavedPaymentMethod;
use Phil\CommerceBundle\Domain\ValueObject\Sellable;
use Phil\CommerceBundle\Domain\ValueObject\SellableReference;
use Phil\CommerceBundle\Tests\Unit\Support\CountingNumbering;
use Phil\CommerceBundle\Tests\Unit\Support\FakeGateway;
use Phil\CommerceBundle\Tests\Unit\Support\FakeOffSessionGateway;
use Phil\CommerceBundle\Tests\Unit\Support\InMemoryPayments;
use Phil\CommerceBundle\Tests\Unit\Support\InMemoryReceipts;
use Phil\Ddd\Exception\DomainError;
use Phil\Ddd\Exception\InvalidValue;
use Phil\Money\Currency;
use Phil\Money\Money;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * The payment and delivery methods a channel allows among the store's, and the receipts a channel issues under its
 * own name.
 */
#[CoversClass(Channel::class)]
#[CoversClass(ChannelMethods::class)]
#[CoversClass(OrderModifier::class)]
#[CoversClass(Payments::class)]
#[CoversClass(Receipts::class)]
#[CoversClass(MethodNotOffered::class)]
#[CoversClass(PaymentRefused::class)]
#[CoversClass(Order::class)]
#[CoversClass(CartIssue::class)]
#[CoversClass(Issuer::class)]
final class ChannelMethodsTest extends TestCase
{
    public function testAChannelAllowsEveryMethodUntilItNamesSome(): void
    {
        $channel = $this->booth();

        self::assertNull($channel->paymentMethods());
        self::assertNull($channel->deliveryMethods());
        self::assertTrue($channel->acceptsPaymentBy('card'));
        self::assertTrue($channel->deliversBy('courier'));

        $channel->acceptPaymentsBy(['cash', 'cash', 'card']);
        $channel->deliverBy([]);

        self::assertSame(['cash', 'card'], $channel->paymentMethods());
        self::assertSame([], $channel->deliveryMethods());
        self::assertTrue($channel->acceptsPaymentBy('cash'));
        self::assertFalse($channel->acceptsPaymentBy('interac'));
        self::assertFalse($channel->deliversBy('courier'));

        $channel->acceptPaymentsBy(null);
        $channel->deliverBy(['pickup']);

        self::assertNull($channel->paymentMethods());
        self::assertSame(['pickup'], $channel->deliveryMethods());
        self::assertTrue($channel->deliversBy('pickup'));
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function invalidMethods(): iterable
    {
        yield 'empty payment' => ['payment', ''];
        yield 'space in a payment method' => ['payment', 'gift card'];
        yield 'long delivery method' => ['delivery', str_repeat('d', 65)];
        yield 'control character' => ['delivery', "pick\nup"];
        yield 'trailing line break' => ['payment', "cash\n"];
    }

    #[DataProvider('invalidMethods')]
    public function testAMethodIsAVisibleName(string $kind, string $method): void
    {
        $channel = $this->booth();

        try {
            'payment' === $kind ? $channel->acceptPaymentsBy(['cash', $method]) : $channel->deliverBy(['pickup', $method]);
            self::fail('A method was accepted.');
        } catch (InvalidValue $invalidValue) {
            self::assertSame(\sprintf('"%s" is not a %s method: 1 to 64 visible ASCII characters.', $method, $kind), $invalidValue->getMessage());
        }

        self::assertNull('payment' === $kind ? $channel->paymentMethods() : $channel->deliveryMethods());
        $channel->deliverBy([str_repeat('d', 64), '!~']);
        self::assertSame([str_repeat('d', 64), '!~'], $channel->deliveryMethods());
    }

    public function testChannelMethodsAskTheOrdersChannel(): void
    {
        $booth = $this->booth();
        $booth->acceptPaymentsBy(['cash']);
        $booth->deliverBy(['pickup']);

        $methods = new ChannelMethods($this->channels($booth));

        self::assertTrue($methods->acceptsPayment('booth', 'cash'));
        self::assertFalse($methods->acceptsPayment('booth', 'card'));
        self::assertTrue($methods->offersDelivery('booth', 'pickup'));
        self::assertFalse($methods->offersDelivery('booth', 'courier'));

        // Without a channel, or one no longer stored, the store's methods alone hold.
        self::assertTrue($methods->acceptsPayment(null, 'card'));
        self::assertTrue($methods->offersDelivery(null, 'courier'));
        self::assertTrue($methods->acceptsPayment('gone', 'card'));
        self::assertTrue($methods->offersDelivery('gone', 'courier'));
    }

    public function testADeliveryMethodTheChannelDoesNotOfferIsRefused(): void
    {
        $booth = $this->booth();
        $booth->deliverBy(['pickup']);

        $modifier = $this->modifier($booth);
        $order = $this->cart('booth');

        $modifier->chooseDeliveryMethod($order, 'pickup');
        self::assertSame('pickup', $order->deliveryMethod());

        try {
            $modifier->chooseDeliveryMethod($order, 'courier');
            self::fail('A method the channel does not offer was chosen.');
        } catch (MethodNotOffered $methodNotOffered) {
            self::assertSame('The delivery method "courier" is not offered through booth.', $methodNotOffered->getMessage());
        }

        self::assertSame('pickup', $order->deliveryMethod());
        $modifier->chooseDeliveryMethod($order, null);
        self::assertNull($order->deliveryMethod());

        $modifier->chooseDeliveryMethod($this->cart(null), 'courier');
        new OrderModifier([], [], [])->chooseDeliveryMethod($order, 'courier');
        self::assertSame('courier', $order->deliveryMethod());
        self::assertInstanceOf(DomainError::class, MethodNotOffered::delivery('x', null));
        self::assertSame('The delivery method "x" is not offered through an order without a channel.', MethodNotOffered::delivery('x', null)->getMessage());
    }

    public function testAReviewKeepsAnIssueOnAMethodTheChannelWithdrew(): void
    {
        $booth = $this->booth();
        $modifier = $this->modifier($booth);
        $order = $this->cart('booth');
        $order->choosePaymentMethod('card');

        $modifier->chooseDeliveryMethod($order, 'courier');

        self::assertSame([], $modifier->review($order, new DateTimeImmutable()));

        $booth->acceptPaymentsBy(['cash']);
        $booth->deliverBy(['pickup']);

        $expected = [CartIssue::paymentMethodWithdrawn('card'), CartIssue::deliveryMethodWithdrawn('courier')];

        self::assertEquals($expected, $modifier->review($order, new DateTimeImmutable()));
        self::assertEquals($expected, $modifier->review($order, new DateTimeImmutable()), 'An issue is kept once.');

        $booth->deliverBy(null);
        self::assertEquals([CartIssue::paymentMethodWithdrawn('card')], $modifier->review($order, new DateTimeImmutable()));

        $booth->deliverBy(['pickup']);
        self::assertEquals($expected, $modifier->review($order, new DateTimeImmutable()));

        $order->chooseDeliveryMethod('pickup');
        $order->choosePaymentMethod('cash');
        self::assertSame([], $order->issues());
        self::assertSame([], $modifier->review($order, new DateTimeImmutable()));
    }

    public function testTheStoreAndTheChannelBothAcceptAPaymentMethod(): void
    {
        $booth = $this->booth();
        $booth->acceptPaymentsBy(['bitcoin', 'cash']);

        $modifier = new OrderModifier([], [], [], paymentMethods: new PaymentMethods([], ['cash']), channelMethods: new ChannelMethods($this->channels($booth)));
        $order = $this->cart('booth');
        $order->choosePaymentMethod('bitcoin');

        self::assertEquals([CartIssue::paymentMethodWithdrawn('bitcoin')], $modifier->review($order, new DateTimeImmutable()), 'The store does not accept it.');

        $order->choosePaymentMethod('cash');
        self::assertSame([], $modifier->review($order, new DateTimeImmutable()));
    }

    public function testTheChannelAloneReviewsThePaymentMethod(): void
    {
        $booth = $this->booth();
        $booth->acceptPaymentsBy(['card']);

        $modifier = new OrderModifier([], [], [], channelMethods: new ChannelMethods($this->channels($booth)));
        $order = $this->cart('booth');
        $order->choosePaymentMethod('card');

        self::assertSame([], $modifier->review($order, new DateTimeImmutable()));

        $order->choosePaymentMethod('cash');
        self::assertEquals([CartIssue::paymentMethodWithdrawn('cash')], $modifier->review($order, new DateTimeImmutable()));
    }

    public function testWithoutAnyMethodsThePaymentMethodIsNotReviewed(): void
    {
        $order = $this->cart('booth');
        $order->choosePaymentMethod('card');
        $order->raise(CartIssue::paymentMethodWithdrawn('card'));

        self::assertEquals([CartIssue::paymentMethodWithdrawn('card')], new OrderModifier([], [], [])->review($order, new DateTimeImmutable()));
    }

    public function testChoosingADeliveryMethodKeepsTheOtherIssuesInOrder(): void
    {
        $order = $this->cart('booth');
        $order->chooseDeliveryMethod('courier');
        $order->raise(CartIssue::deliveryMethodWithdrawn('courier'));
        $order->raise(CartIssue::paymentMethodWithdrawn('card'));
        $order->chooseDeliveryMethod('pickup');

        self::assertEquals([CartIssue::paymentMethodWithdrawn('card')], $order->issues());
        self::assertSame([0], array_keys($order->issues()));
    }

    public function testAnIssueStoredBeforeDeliveryIssuesIsReadBack(): void
    {
        $stored = ['kind' => 'payment_method_withdrawn', 'line' => null, 'seen_price' => null, 'new_price' => null, 'payment_method' => 'card'];

        self::assertEquals(CartIssue::paymentMethodWithdrawn('card'), CartIssue::fromArray($stored, Currency::of('CAD')));

        try {
            CartIssue::fromArray(['kind' => 'delivery_method_withdrawn'] + $stored, Currency::of('CAD'));
            self::fail('A withdrawn delivery method without its name was read.');
        } catch (InvalidValue $invalidValue) {
            self::assertSame('A stored withdrawn delivery method names it.', $invalidValue->getMessage());
        }
    }

    public function testAPaymentByAMethodTheChannelRefusesIsNeverStarted(): void
    {
        $booth = $this->booth();
        $booth->acceptPaymentsBy(['cash']);

        $repository = new InMemoryPayments();
        $payments = new Payments([new FakeGateway('card')], $repository, offlineMethods: ['cash', 'cheque'], channelMethods: new ChannelMethods($this->channels($booth)));
        $order = $this->placed('booth');

        foreach (['card' => $payments->start(...), 'cheque' => $payments->declareOffline(...)] as $method => $pay) {
            try {
                $pay($order, $method, new DateTimeImmutable());
                self::fail('A payment the channel refuses was started.');
            } catch (PaymentRefused $paymentRefused) {
                self::assertSame(\sprintf('The payment method "%s" is not accepted through booth.', $method), $paymentRefused->getMessage());
            }
        }

        self::assertSame([], $repository->payments);
        self::assertSame(0, $order->paymentsStarted());

        $cash = $payments->declareOffline($order, 'cash', new DateTimeImmutable(), $this->cad(100));
        [$card] = $payments->start($this->placed(null), 'card', new DateTimeImmutable());
        self::assertSame(['cash', 'card'], [$cash->method, $card->method]);
        self::assertSame('The payment method "x" is not accepted through an order without a channel.', PaymentRefused::notAcceptedThere('x', null)->getMessage());
    }

    public function testASavedMethodTheChannelRefusesIsNeverCharged(): void
    {
        $booth = $this->booth();
        $booth->acceptPaymentsBy(['cash']);

        $repository = new InMemoryPayments();
        $gateway = new FakeOffSessionGateway('card', GatewayCapabilities::of(GatewayCapability::OffSessionCharge));
        $payments = new Payments([$gateway], $repository, channelMethods: new ChannelMethods($this->channels($booth)));
        $order = $this->placed('booth');

        try {
            $payments->prepareOffSessionCharge($order, SavedPaymentMethod::of('card', 'cus_1', 'pm_1'), 'balance', new DateTimeImmutable());
            self::fail('A saved method the channel refuses was charged.');
        } catch (PaymentRefused $paymentRefused) {
            self::assertSame('The payment method "card" is not accepted through booth.', $paymentRefused->getMessage());
        }

        self::assertSame([], $repository->payments);
        self::assertSame([], $gateway->charges);
        self::assertSame(0, $order->paymentsStarted());

        $booth->acceptPaymentsBy(['cash', 'card']);
        self::assertSame('card', $payments->prepareOffSessionCharge($order, SavedPaymentMethod::of('card', 'cus_1', 'pm_1'), 'balance', new DateTimeImmutable())->method);
    }

    public function testAChannelIssuesItsReceiptsUnderItsOwnName(): void
    {
        $booth = $this->booth();
        $issuer = Issuer::of('Le Kiosque', ['Stand 12'], ['GST' => '123456789 RT0001'], ['514 555-0100', 'kiosque.example.ca'], 'kiosque');
        $booth->issueDocumentsAs($issuer);
        $repository = new InMemoryReceipts();
        $receipts = new Receipts(new CountingNumbering(), $repository, ['name' => 'Le Magasin', 'address' => [], 'tax_numbers' => []], $this->channels($booth, $this->booth('web')));

        $receipt = $receipts->issue($this->placed('booth'), new DateTimeImmutable());
        self::assertSame($issuer->toArray(), $receipt->issuer->toArray());
        self::assertSame($issuer->toArray(), $receipts->credit($receipt, new DateTimeImmutable())->issuer->toArray(), 'A credit note keeps the issuer of its receipt.');

        $booth->issueDocumentsAs(null);
        self::assertNull($booth->documentIssuer());

        foreach (['booth', 'web', 'gone', null] as $index => $channel) {
            self::assertSame('Le Magasin', $receipts->issue($this->placed($channel, 'T-'.$index), new DateTimeImmutable())->issuer->name);
        }

        $withoutChannels = new Receipts(new CountingNumbering(), $repository, ['name' => 'Le Magasin', 'address' => [], 'tax_numbers' => []]);
        $booth->issueDocumentsAs($issuer);
        self::assertSame('Le Magasin', $withoutChannels->issue($this->placed('booth', 'S-9'), new DateTimeImmutable())->issuer->name);
    }

    public function testAnIssuerHasItsContactLinesAndItsLogo(): void
    {
        $issuer = Issuer::of('Shop', contact: ['514 555-0100'], logo: 'main');

        self::assertSame(['514 555-0100'], $issuer->contact);
        self::assertSame('main', $issuer->logo);
        self::assertEquals($issuer, Issuer::fromArray($issuer->toArray()));
        self::assertEquals(Issuer::of('Shop', ['1 rue'], ['GST' => '1']), Issuer::fromArray(['name' => 'Shop', 'address' => ['1 rue'], 'tax_numbers' => ['GST' => '1']]), 'An issuer stored before its contact lines and logo is read without them.');
        self::assertSame(str_repeat('l', 64), Issuer::of('Shop', logo: str_repeat('l', 64))->logo);
    }

    /**
     * @return iterable<string, array{list<string>, string|null, string}>
     */
    public static function invalidIssuers(): iterable
    {
        yield 'blank contact line' => [['514 555-0100', ' '], null, 'An address line, a contact line or a registration number is never blank.'];
        yield 'empty logo' => [[], '', '"" is not a logo name: 1 to 64 visible ASCII characters.'];
        yield 'logo with a space' => [[], 'main logo', '"main logo" is not a logo name: 1 to 64 visible ASCII characters.'];
        yield 'logo with a trailing line break' => [[], "main\n", "\"main\n\" is not a logo name: 1 to 64 visible ASCII characters."];
        yield 'long logo' => [[], str_repeat('l', 65), \sprintf('"%s" is not a logo name: 1 to 64 visible ASCII characters.', str_repeat('l', 65))];
    }

    /**
     * @param list<string> $contact
     */
    #[DataProvider('invalidIssuers')]
    public function testAnInvalidContactOrLogoIsRefused(array $contact, ?string $logo, string $message): void
    {
        try {
            Issuer::of('Shop', contact: $contact, logo: $logo);
            self::fail('An invalid issuer was made.');
        } catch (InvalidValue $invalidValue) {
            self::assertSame($message, $invalidValue->getMessage());
        }
    }

    private function modifier(Channel $channel): OrderModifier
    {
        return new OrderModifier([], [], [], paymentMethods: new PaymentMethods([new FakeGateway('card')], ['cash']), channelMethods: new ChannelMethods($this->channels($channel)));
    }

    private function booth(string $code = 'booth'): Channel
    {
        return Channel::create($code, 'Le Kiosque', Currency::of('CAD'), 'fr_CA');
    }

    private function cart(?string $channel, string $number = 'C-1'): Order
    {
        $order = Order::open($number, Currency::of('CAD'));
        $order->changeChannel($channel);

        return $order;
    }

    private function placed(?string $channel, string $number = 'S-1'): Order
    {
        $order = $this->cart($channel, $number);
        $order->add(Sellable::of(SellableReference::of('product', 'dice'), 'Dice', $this->cad(1_000), 'goods'), 1, $this->cad(1_000));
        $order->place(new DateTimeImmutable());

        return $order;
    }

    private function cad(int $cents): Money
    {
        return Money::of($cents, Currency::of('CAD'));
    }

    private function channels(Channel ...$channels): ChannelRepository
    {
        return new readonly class(array_values($channels)) implements ChannelRepository {
            /** @param list<Channel> $channels */
            public function __construct(private array $channels)
            {
            }

            #[Override]
            public function find(string $code): ?Channel
            {
                return array_find($this->channels, static fn (Channel $channel): bool => $channel->code === $code);
            }

            #[Override]
            public function all(): array
            {
                return $this->channels;
            }

            #[Override]
            public function add(Channel $channel): void
            {
            }
        };
    }
}
