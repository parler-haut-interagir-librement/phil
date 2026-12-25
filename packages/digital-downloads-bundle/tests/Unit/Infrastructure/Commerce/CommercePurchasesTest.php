<?php

declare(strict_types=1);

namespace Phil\DigitalDownloadsBundle\Tests\Unit\Infrastructure\Commerce;

use DateTimeImmutable;
use Override;
use Phil\CommerceBundle\Domain\Event\OrderCancelled;
use Phil\CommerceBundle\Domain\Event\OrderPurchased;
use Phil\CommerceBundle\Domain\Event\OrderRefunded;
use Phil\CommerceBundle\Domain\Model\Order;
use Phil\CommerceBundle\Domain\Model\Payment;
use Phil\CommerceBundle\Domain\Model\Refund;
use Phil\CommerceBundle\Domain\Order\OrderState;
use Phil\CommerceBundle\Domain\Payment\PaymentEvent;
use Phil\CommerceBundle\Domain\ValueObject\PaymentNotification;
use Phil\CommerceBundle\Domain\ValueObject\Sellable;
use Phil\CommerceBundle\Domain\ValueObject\SellableReference;
use Phil\DigitalDownloads\Downloads;
use Phil\DigitalDownloads\Entitlement;
use Phil\DigitalDownloads\File;
use Phil\DigitalDownloads\Format;
use Phil\DigitalDownloads\Memory\InMemoryCatalog;
use Phil\DigitalDownloads\Memory\InMemoryEntitlementStore;
use Phil\DigitalDownloads\Product;
use Phil\DigitalDownloadsBundle\Application\Recipient;
use Phil\DigitalDownloadsBundle\Infrastructure\Commerce\CommercePurchases;
use Phil\DigitalDownloadsBundle\Infrastructure\Mailer\DownloadMail;
use Phil\DigitalDownloadsBundle\Infrastructure\Mailer\DownloadPages;
use Phil\DigitalDownloadsBundle\Tests\Unit\Fixture\FixedRecipients;
use Phil\DigitalDownloadsBundle\Tests\Unit\Fixture\InMemoryOrders;
use Phil\DigitalDownloadsBundle\Tests\Unit\Fixture\InMemoryPayments;
use Phil\DigitalDownloadsBundle\Tests\Unit\Fixture\InMemoryRefunds;
use Phil\DigitalDownloadsBundle\Tests\Unit\Fixture\RecordingLogger;
use Phil\DigitalDownloadsBundle\Tests\Unit\Fixture\Web;
use Phil\Money\Currency;
use Phil\Money\Money;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\HttpFoundation\UriSigner;
use Symfony\Component\Mailer\Exception\TransportException;
use Symfony\Component\Mime\Exception\RfcComplianceException;

#[CoversClass(CommercePurchases::class)]
#[UsesClass(Recipient::class)]
#[UsesClass(DownloadPages::class)]
#[UsesClass(DownloadMail::class)]
final class CommercePurchasesTest extends TestCase
{
    private const string ORDER = 'A-1001';

    private InMemoryEntitlementStore $store;

    private InMemoryOrders $orders;

    private InMemoryPayments $payments;

    private InMemoryRefunds $refunds;

    private FixedRecipients $recipients;

    private RecordingLogger $logger;

    private Downloads $downloads;

    private int $notifications = 0;

    #[Override]
    protected function setUp(): void
    {
        $this->store = new InMemoryEntitlementStore();
        $this->orders = new InMemoryOrders();
        $this->payments = new InMemoryPayments();
        $this->refunds = new InMemoryRefunds();
        $this->recipients = new FixedRecipients([self::ORDER => new Recipient('Ada@Example.org', 'Ada Lovelace')]);
        $this->logger = new RecordingLogger();
        $this->downloads = new Downloads($this->store, new InMemoryCatalog([$this->product('guide'), $this->product('album')]), new UriSigner('test-secret'), new MockClock('2026-12-09 10:00:00'));
    }

    public function testThePaidDownloadsAreGrantedToTheBuyerOnceEachWhateverTheirQuantity(): void
    {
        $this->order(['download:guide' => 3, 'download:album' => 1, 'product:dice' => 2]);

        $granted = $this->bridge()->purchased($this->purchase());

        self::assertSame([['guide', 'Ada@example.org', 'Ada Lovelace', self::ORDER], ['album', 'Ada@example.org', 'Ada Lovelace', self::ORDER]], $this->rights($granted));
        self::assertSame([[self::ORDER, 'customer-7']], $this->recipients->asked);
        self::assertSame([], $this->logger->records);
    }

    public function testTheBuyerGetsTheirDownloadPageByEmail(): void
    {
        $web = new Web();
        $this->recipients = new FixedRecipients([self::ORDER => new Recipient('ada@example.org', 'Ada', 'fr')]);
        $this->order(['download:guide' => 1, 'download:album' => 1]);

        $this->bridge(pages: new DownloadPages($this->downloads, $web->urls, $web->mail))->purchased($this->purchase());

        self::assertCount(1, $web->transport->sent);
        self::assertSame('Vos téléchargements', $web->transport->sent[0]->getSubject());
        self::assertSame('ada@example.org', $web->transport->sent[0]->getTo()[0]->getAddress());
        self::assertCount(2, $this->downloads->shelf($web->lastSecret())->holdings ?? []);
        self::assertSame([], $this->logger->records);
    }

    public function testAnOrderWithoutDownloadsSendsNoPage(): void
    {
        $web = new Web();
        $this->order(['download:poster' => 1]);

        $this->bridge(pages: new DownloadPages($this->downloads, $web->urls, $web->mail))->purchased($this->purchase());

        self::assertSame([], $web->transport->sent);
    }

    public function testAPageTheTransportRefusesIsLoggedWithoutTheAddress(): void
    {
        $web = new Web();
        $web->transport->refuses = true;
        $web->transport->refusal = '550 5.1.1 <Ada@example.org>: user unknown';
        $this->order(['download:guide' => 1]);
        $old = $this->downloads->issuePage('Ada@example.org');

        $granted = $this->bridge(pages: new DownloadPages($this->downloads, $web->urls, $web->mail))->purchased($this->purchase());

        self::assertCount(1, $granted);
        self::assertSame([['error', '{what} was not sent: {error}, code {code}.', ['order' => self::ORDER, 'what' => 'The download page of the order '.self::ORDER, 'error' => TransportException::class, 'code' => 550]]], $this->logger->records);
        self::assertNotNull($this->downloads->shelf($old), 'The link the buyer already has still works.');
    }

    #[TestWith(['jean..doux@example.org'])]
    #[TestWith(['a,b@example.org'])]
    public function testAnAddressNoEmailCanBeWrittenToIsGrantedItsFilesAndLogged(string $email): void
    {
        $web = new Web();
        $this->recipients = new FixedRecipients([self::ORDER => new Recipient($email)]);
        $this->order(['download:guide' => 1]);

        self::assertCount(1, $this->bridge(pages: new DownloadPages($this->downloads, $web->urls, $web->mail))->purchased($this->purchase()));
        self::assertCount(1, $this->logger->records);
        self::assertSame(['order' => self::ORDER, 'what' => 'The download page of the order '.self::ORDER, 'error' => RfcComplianceException::class, 'code' => 0], $this->logger->records[0][2]);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function names(): iterable
    {
        yield 'nothing' => [''];
        yield 'an invisible character' => ["Ada\u{200C}Lovelace"];
        yield 'too long beside the order' => [str_repeat('a', 192)];
    }

    #[DataProvider('names')]
    public function testANameThatCannotBeStampedIsLeftOut(string $name): void
    {
        $this->recipients = new FixedRecipients([self::ORDER => new Recipient('ada@example.org', $name)]);
        $this->order(['download:guide' => 1, 'download:album' => 1]);

        $granted = $this->bridge()->purchased($this->purchase());

        self::assertSame([['guide', 'ada@example.org', null, self::ORDER], ['album', 'ada@example.org', null, self::ORDER]], $this->rights($granted));
        self::assertSame([['warning', 'The name of the buyer of the order {order} cannot be stamped: the PDF carry the address instead.', ['order' => self::ORDER]]], $this->logger->records);
    }

    public function testAProductSoldUnderTwoTypesIsGrantedOnce(): void
    {
        $this->order(['download:guide' => 1, 'ebook:guide' => 1]);

        $granted = $this->bridge(['download', 'ebook'])->purchased($this->purchase());

        self::assertSame([['guide', 'Ada@example.org', 'Ada Lovelace', self::ORDER]], $this->rights($granted));
    }

    public function testOnlyTheTypesGivenAreDownloads(): void
    {
        $this->order(['download:guide' => 1, 'ebook:album' => 1]);

        self::assertSame([['album', 'Ada@example.org', 'Ada Lovelace', self::ORDER]], $this->rights($this->bridge(['ebook'])->purchased($this->purchase())));
    }

    public function testAPaymentNotifiedTwiceGrantsOnce(): void
    {
        $this->order(['download:guide' => 1]);
        $first = $this->bridge()->purchased($this->purchase());

        $second = $this->bridge()->purchased($this->purchase());

        self::assertSame($first[0]->id, $second[0]->id);
        self::assertCount(1, $this->store->forOrder(self::ORDER));
    }

    public function testAnOrderWithoutDownloadsAsksForNoAddress(): void
    {
        $this->order(['product:dice' => 1]);

        self::assertSame([], $this->bridge()->purchased($this->purchase()));
        self::assertSame([], $this->recipients->asked);
    }

    public function testAnOrderTheShopNoLongerFindsGrantsNothing(): void
    {
        self::assertSame([], $this->bridge()->purchased($this->purchase()));
        self::assertSame([], $this->recipients->asked);
    }

    public function testAnOrderWithoutAnAddressIsLoggedAndGrantsNothing(): void
    {
        $this->order(['download:guide' => 1], 'A-2002');

        self::assertSame([], $this->bridge()->purchased($this->purchase('A-2002')));
        self::assertSame([['error', 'The order {order} sells downloads but has no address to deliver them to.', ['order' => 'A-2002']]], $this->logger->records);
        self::assertSame([], $this->store->forOrder('A-2002'));
    }

    public function testAProductTheCatalogueLacksIsLoggedAndTheOthersAreGranted(): void
    {
        $this->order(['download:gone' => 1, 'download:guide' => 1]);

        $granted = $this->bridge()->purchased($this->purchase());

        self::assertSame([['guide', 'Ada@example.org', 'Ada Lovelace', self::ORDER]], $this->rights($granted));
        self::assertCount(1, $this->logger->records);
        [$level, $message, $context] = $this->logger->records[0];
        self::assertSame('error', $level);
        self::assertSame('The product {product} of the order {order} was not granted: {reason}', $message);
        self::assertSame('gone', $context['product']);
        self::assertSame(self::ORDER, $context['order']);
        self::assertSame('The catalogue has no product gone.', $context['reason']);
        self::assertArrayHasKey('exception', $context);
    }

    public function testARecipientWithoutANameHasTheAddressStamped(): void
    {
        $this->recipients = new FixedRecipients([self::ORDER => new Recipient('ada@example.org')]);
        $this->order(['download:guide' => 1]);

        self::assertNull($this->bridge()->purchased($this->purchase())[0]->buyer);
    }

    public function testARefundInFullRevokesTheOrderOnceExecutedBeforeTheProcessorSaysSo(): void
    {
        $payment = $this->granted(5_000);
        $this->refund($payment, 3_000);
        $this->refund($payment, 2_000);

        $revoked = $this->bridge()->refunded($this->refunded());

        self::assertSame(['guide'], array_map(static fn (Entitlement $right): string => $right->product, $revoked));
        self::assertTrue($this->store->forOrder(self::ORDER)[0]->isRevoked());
    }

    public function testARefundTheProcessorReportedInFullRevokesTheOrder(): void
    {
        $payment = $this->granted(5_000);
        $payment->apply(PaymentNotification::of('refund-1', 'ref', PaymentEvent::Refunded, $this->cad(5_000)));

        self::assertCount(1, $this->bridge()->refunded($this->refunded()));
    }

    public function testThePaymentsRefundedAmountCountsWhenItExceedsTheExecutedRefunds(): void
    {
        $payment = $this->granted(5_000);
        $payment->apply(PaymentNotification::of('refund-1', 'ref', PaymentEvent::Refunded, $this->cad(5_000)));
        $this->refund($payment, 1_000);

        self::assertCount(1, $this->bridge()->refunded($this->refunded()));
    }

    public function testAPartialRefundRevokesNothing(): void
    {
        $payment = $this->granted(5_000);
        $this->refund($payment, 4_999);

        self::assertSame([], $this->bridge()->refunded($this->refunded()));
        self::assertFalse($this->store->forOrder(self::ORDER)[0]->isRevoked());
    }

    public function testARefundGrantedButNotExecutedDoesNotCount(): void
    {
        $payment = $this->granted(5_000);
        $this->refunds->addRefund(Refund::grant($payment, $this->cad(5_000), 'asked', 'staff', new DateTimeImmutable()));

        self::assertSame([], $this->bridge()->refunded($this->refunded()));
    }

    public function testEveryCapturedPaymentHasToGoBack(): void
    {
        $this->granted(3_000);
        $second = $this->captured(2_000);
        $this->refund($second, 2_000);

        self::assertSame([], $this->bridge()->refunded($this->refunded()));
    }

    public function testEveryCapturedPaymentRefundedRevokesTheOrder(): void
    {
        $first = $this->granted(3_000);
        $second = $this->captured(2_000);
        $this->refund($first, 3_000);
        $this->refund($second, 2_000);

        self::assertCount(1, $this->bridge()->refunded($this->refunded()));
    }

    public function testAPaymentNeverCapturedIsLeftOut(): void
    {
        $order = $this->order(['download:guide' => 1]);
        $this->payments->add(Payment::create($order, 'card', $this->cad(5_000), new DateTimeImmutable()));
        $payment = $this->captured(5_000);
        $this->bridge()->purchased($this->purchase());
        $this->refund($payment, 5_000);

        self::assertCount(1, $this->bridge()->refunded($this->refunded()));
    }

    public function testADisputeLostGivesTheWholePaymentBack(): void
    {
        $payment = $this->granted(5_000);
        $payment->apply(PaymentNotification::of('dispute-1', 'ref', PaymentEvent::DisputeOpened));
        $payment->apply(PaymentNotification::of('dispute-2', 'ref', PaymentEvent::DisputeLost));

        self::assertCount(1, $this->bridge()->refunded($this->refunded()));
    }

    public function testAnOrderWithoutACapturedPaymentIsNotRevokedOnARefund(): void
    {
        $this->order(['download:guide' => 1]);
        $this->bridge()->purchased($this->purchase());

        self::assertSame([], $this->bridge()->refunded($this->refunded()));
    }

    public function testACancelledOrderIsRevoked(): void
    {
        $this->granted(5_000);

        $revoked = $this->bridge()->cancelled(new OrderCancelled(self::ORDER, OrderState::Placed, null, 'customer-7', false, 'staff', new DateTimeImmutable()));

        self::assertCount(1, $revoked);
        self::assertTrue($this->store->forOrder(self::ORDER)[0]->isRevoked());
    }

    /**
     * @param list<string> $types
     */
    private function bridge(array $types = ['download'], ?DownloadPages $pages = null): CommercePurchases
    {
        return new CommercePurchases($this->downloads, $this->orders, $this->payments, $this->refunds, $this->recipients, $types, $this->logger, $pages);
    }

    /**
     * @param array<string, int> $lines quantities by sellable reference
     */
    private function order(array $lines, string $number = self::ORDER): Order
    {
        $order = Order::open($number, Currency::of('CAD'));

        foreach ($lines as $reference => $quantity) {
            $price = $this->cad(1_000);
            $order->add(Sellable::of(SellableReference::fromValue($reference), $reference, $price, 'digital'), $quantity, $price);
        }

        $this->orders->add($order);

        return $order;
    }

    /**
     * The order of a guide, paid by one captured payment of the amount, and its guide granted.
     */
    private function granted(int $minorUnits): Payment
    {
        $this->order(['download:guide' => 1]);
        $payment = $this->captured($minorUnits);
        $this->bridge()->purchased($this->purchase());

        return $payment;
    }

    private function captured(int $minorUnits): Payment
    {
        $payment = Payment::create($this->orders->find(self::ORDER) ?? self::fail(), 'card', $this->cad($minorUnits), new DateTimeImmutable());
        $payment->apply(PaymentNotification::of('capture-'.++$this->notifications, 'ref', PaymentEvent::Captured));

        $this->payments->add($payment);

        return $payment;
    }

    private function refund(Payment $payment, int $minorUnits): void
    {
        $refund = Refund::grant($payment, $this->cad($minorUnits), 'asked', 'staff', new DateTimeImmutable());
        $refund->execute('staff', new DateTimeImmutable());

        $this->refunds->addRefund($refund);
    }

    private function purchase(string $order = self::ORDER): OrderPurchased
    {
        return new OrderPurchased($order, null, 'customer-7', $this->cad(1_000), new DateTimeImmutable());
    }

    private function refunded(): OrderRefunded
    {
        return new OrderRefunded(self::ORDER, 'refund', 'payment', null, 'customer-7', $this->cad(1_000), new DateTimeImmutable());
    }

    private function cad(int $minorUnits): Money
    {
        return Money::of($minorUnits, Currency::of('CAD'));
    }

    private function product(string $id): Product
    {
        return new Product($id, [new File('main', 'The file', '1', [new Format('pdf', $id.'.pdf', Format::PDF, $id.'.pdf', 100)])]);
    }

    /**
     * @param list<Entitlement> $rights
     *
     * @return list<array{string, string, ?string, string}>
     */
    private function rights(array $rights): array
    {
        return array_map(static fn (Entitlement $right): array => [$right->product, $right->email, $right->buyer, $right->order], $rights);
    }
}
