<?php

declare(strict_types=1);

namespace Phil\CommercePosBundle\Tests\Unit\Application;

use DateTimeImmutable;
use Override;
use Phil\CommerceBundle\Application\NotificationOutcome;
use Phil\CommerceBundle\Domain\Exception\InvalidNotification;
use Phil\CommerceBundle\Domain\Model\Order;
use Phil\CommerceBundle\Domain\Model\Payment;
use Phil\CommerceBundle\Domain\Payment\PaymentEvent;
use Phil\CommerceBundle\Domain\Payment\PaymentState;
use Phil\CommercePosBundle\Application\TerminalAdapters;
use Phil\CommercePosBundle\Application\TerminalGateway;
use Phil\CommercePosBundle\Application\TerminalPayments;
use Phil\CommercePosBundle\Domain\Model\CashSession;
use Phil\CommercePosBundle\Domain\Model\Terminal;
use Phil\CommercePosBundle\Infrastructure\Terminal\FakePaymentTerminal;
use Phil\CommercePosBundle\Tests\Unit\Support\OtherProcessor;
use Phil\CommercePosBundle\Tests\Unit\Support\Till;
use Phil\Money\Currency;
use Phil\Money\Money;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Two processors at the same register: the secret of one signs nothing for the payments of the other.
 */
#[CoversClass(TerminalGateway::class)]
#[CoversClass(TerminalAdapters::class)]
#[CoversClass(TerminalPayments::class)]
final class TwoTerminalProcessorsTest extends TestCase
{
    private const string ELSEWHERE = 'The payment was not presented on a terminal of the processor that sent the notification.';

    private OtherProcessor $other;

    private Till $till;

    private DateTimeImmutable $at;

    private CashSession $session;

    #[Override]
    protected function setUp(): void
    {
        $this->at = new DateTimeImmutable('2026-12-28 10:00:00');
        $this->use(new OtherProcessor());
    }

    /**
     * @return iterable<string, array{PaymentEvent|string}>
     */
    public static function events(): iterable
    {
        yield 'captured' => [PaymentEvent::Captured];
        yield 'failed' => [PaymentEvent::Failed];
        yield 'a status the adapter does not know' => ['on_hold'];
    }

    #[DataProvider('events')]
    public function testAProcessorSaysNothingOfThePaymentOfAnother(PaymentEvent|string $event): void
    {
        $onFake = $this->charge('t1');
        $onOther = $this->charge('t2', 'A-2');

        $this->assertRefused($this->signedByOther('evt-1', $onFake, $event), $onFake);
        $this->assertRefused($this->till->terminal->notification('evt-1', $onOther->id, $event), $onOther);
    }

    public function testEachProcessorSettlesItsOwnPayments(): void
    {
        $onFake = $this->charge('t1');
        $onOther = $this->charge('t2', 'A-2');

        self::assertSame([NotificationOutcome::Applied, $onOther], $this->notify($this->signedByOther('evt-1', $onOther, PaymentEvent::Captured)));
        self::assertSame([NotificationOutcome::Applied, $onFake], $this->notify($this->till->terminal->notification('evt-1', $onFake->id, PaymentEvent::Captured)));
        self::assertSame([PaymentState::Completed, PaymentState::Completed], [$onFake->state(), $onOther->state()]);
        self::assertCount(2, $this->till->pos->payments);
    }

    public function testAProcessorRecordsNoRefundOfAnother(): void
    {
        $payment = $this->charge('t1');
        $this->notify($this->till->terminal->notification('evt-1', $payment->id, PaymentEvent::Captured));

        try {
            $this->notify($this->signedByOther('evt-2', $payment, PaymentEvent::Refunded, $this->cad(499)));
            self::fail('A processor refunded the payment of another.');
        } catch (InvalidNotification $invalidNotification) {
            self::assertSame(self::ELSEWHERE, $invalidNotification->getMessage());
        }

        self::assertSame([0, PaymentState::Completed], [$payment->refunded->minorUnits, $payment->state()]);

        $this->till->payments->refund($payment, $this->cad(499), 'refund-1');

        self::assertCount(1, $this->till->terminal->refunded());
        self::assertSame([], $this->other->processor->refunded());
    }

    public function testARetiredTerminalStillSettlesWhatItTook(): void
    {
        $payment = $this->charge('t1');
        $this->till->pos->terminals['t1']->retire();

        self::assertSame([NotificationOutcome::Applied, $payment], $this->notify($this->till->terminal->notification('evt-1', $payment->id, PaymentEvent::Captured)));
    }

    #[DataProvider('events')]
    public function testNobodySettlesThePaymentOfATerminalThatIsGone(PaymentEvent|string $event): void
    {
        $payment = $this->charge('t1');
        unset($this->till->pos->terminals['t1']);

        $this->assertRefused($this->till->terminal->notification('evt-1', $payment->id, $event), $payment);
        $this->assertRefused($this->signedByOther('evt-1', $payment, $event), $payment);
    }

    public function testATerminalThatChangedAdapterNoLongerAnswersToTheFormerOne(): void
    {
        $payment = $this->charge('t1');
        $this->till->pos->terminals['t1'] = Terminal::of('t1', $this->till->registers->get('front'), 'other', 'tmr_1', 'Replaced', true);

        $this->assertRefused($this->till->terminal->notification('evt-1', $payment->id, PaymentEvent::Captured), $payment);
    }

    public function testATerminalWhoseAdapterIsNoLongerRegisteredAnswersToNobody(): void
    {
        $payment = $this->charge('t1');
        $this->till->pos->terminals['t1'] = Terminal::of('t1', $this->till->registers->get('front'), 'gone', 'tmr_1', 'Replaced', true);

        $this->assertRefused($this->till->terminal->notification('evt-1', $payment->id, PaymentEvent::Captured), $payment);
    }

    public function testAnAdapterThatTakesTheNameOfAnotherDoesNotSettleItsPayments(): void
    {
        $this->use(new OtherProcessor(FakePaymentTerminal::NAME));
        $payment = $this->charge('t1');

        $this->assertRefused($this->signedByOther('evt-1', $payment, PaymentEvent::Captured), $payment);
    }

    public function testASecondAccountOfTheSameProcessorDoesNotSettleThePaymentsOfTheFirst(): void
    {
        $this->use(new OtherProcessor('fake_backstore', FakePaymentTerminal::SIGNATURE_HEADER));
        $payment = $this->charge('t1');
        [$payload, $headers] = $this->other->processor->notification('evt-1', $payment->id, PaymentEvent::Captured);

        $this->assertRefused([$payload, $headers], $payment, "The fake terminal's signature does not verify.");
    }

    public function testAPaymentOfTheCoreNeverPresentedIsSettledByNoProcessor(): void
    {
        [$payment] = $this->till->payments->start($this->placed('A-1'), 'card_present', $this->at);

        foreach ([PaymentEvent::Captured, 'on_hold'] as $event) {
            self::assertSame([NotificationOutcome::UnknownPayment, null], $this->notify($this->till->terminal->notification('evt-1', $payment->id, $event)));
        }

        self::assertSame(PaymentState::Processing, $payment->state());

        [$payload, $headers] = $this->till->terminal->notification('evt-1', $payment->id, PaymentEvent::Captured);
        [$outcome, $applied, $notification] = $this->till->payments->notify('card_present', $payload, $headers);

        self::assertSame([NotificationOutcome::Ignored, null, 'evt-1', TerminalGateway::NOT_PRESENTED], [$outcome, $applied, $notification->id, $notification->ignoredType]);
    }

    /**
     * @param array{string, array<string, list<string>>} $notification
     */
    private function assertRefused(array $notification, Payment $payment, string $message = self::ELSEWHERE): void
    {
        [$payload, $headers] = $notification;

        foreach ([
            fn (): array => $this->till->terminalPayments->notify($payload, $headers, $this->at),
            // The core's own webhook may be routed for the terminals' method too.
            fn (): array => $this->till->payments->notify('card_present', $payload, $headers),
        ] as $notify) {
            try {
                $notify();
                self::fail('A notification settled the payment of another processor.');
            } catch (InvalidNotification $invalidNotification) {
                self::assertSame($message, $invalidNotification->getMessage());
            }
        }

        $presented = $this->till->pos->terminalPayments[$payment->id];
        self::assertSame([PaymentState::Processing, false, false, null], [$payment->state(), $presented->isCounted(), $presented->needsReview(), $presented->unknownStatus()]);
        self::assertSame([], $this->till->pos->payments);
    }

    /**
     * @param array{string, array<string, list<string>>} $notification
     *
     * @return array{NotificationOutcome, ?Payment}
     */
    private function notify(array $notification): array
    {
        return $this->till->terminalPayments->notify(...$notification, at: $this->at);
    }

    /**
     * @return array{string, array<string, list<string>>}
     */
    private function signedByOther(string $id, Payment $payment, PaymentEvent|string $event, ?Money $amount = null): array
    {
        [$payload, $headers] = $this->other->processor->notification($id, $payment->id, $event, $amount);

        return [$payload, [OtherProcessor::SIGNATURE_HEADER => $headers[FakePaymentTerminal::SIGNATURE_HEADER]]];
    }

    private function use(OtherProcessor $other): void
    {
        $this->other = $other;
        $this->till = new Till(otherTerminals: [$other]);
        $this->till->registers->addTerminal('t1', 'front', 'fake', 'tmr_1', 'Counter reader');
        $this->till->registers->addTerminal('t2', 'front', $other->name(), 'tmr_2', 'Second reader');

        $this->session = $this->till->sessions->open('front', 'ada', $this->cad(0), $this->at);
    }

    private function charge(string $terminal, string $number = 'A-1'): Payment
    {
        return $this->till->terminalPayments->charge($this->placed($number), $this->session, $terminal, $this->at);
    }

    private function placed(string $number): Order
    {
        $order = $this->till->cart(['TEA' => 1], $number);
        $this->till->checkout->ring($order, $this->session, 'ada', $this->at);

        return $order;
    }

    private function cad(int $minorUnits): Money
    {
        return Money::of($minorUnits, Currency::of('CAD'));
    }
}
