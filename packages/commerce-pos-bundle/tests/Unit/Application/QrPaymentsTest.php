<?php

declare(strict_types=1);

namespace Phil\CommercePosBundle\Tests\Unit\Application;

use DateTimeImmutable;
use Override;
use Phil\CommerceBundle\Domain\Model\Order;
use Phil\CommerceBundle\Domain\Payment\PaymentEvent;
use Phil\CommerceBundle\Domain\Payment\PaymentState;
use Phil\CommerceBundle\Domain\ValueObject\PaymentNotification;
use Phil\CommercePosBundle\Application\QrPayment;
use Phil\CommercePosBundle\Application\QrPayments;
use Phil\CommercePosBundle\Domain\Exception\PosRefused;
use Phil\CommercePosBundle\Domain\Model\CashSession;
use Phil\CommercePosBundle\Tests\Unit\Support\Till;
use Phil\Money\Currency;
use Phil\Money\Money;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * At a convention, the terminal has no network: the customer scans a QR code and pays on their phone.
 */
#[CoversClass(QrPayments::class)]
#[CoversClass(QrPayment::class)]
#[CoversClass(PosRefused::class)]
final class QrPaymentsTest extends TestCase
{
    private Till $till;

    private DateTimeImmutable $at;

    private CashSession $session;

    #[Override]
    protected function setUp(): void
    {
        $this->till = new Till();
        $this->at = new DateTimeImmutable('2026-12-12 10:00:00');
        $this->session = $this->till->sessions->open('front', 'ada', Money::of(0, Currency::of('CAD')), $this->at);
    }

    public function testTheCustomerPaysOnTheirPhoneAndTheSessionCountsItOnceCaptured(): void
    {
        $order = $this->rung();

        $qr = $this->till->qrPayments->present($order, $this->session, 'online', $this->at);

        self::assertSame('https://pay.example/'.$qr->payment->id, $qr->url);
        self::assertSame([4_200, PaymentState::Processing], [$qr->payment->amount->minorUnits, $qr->payment->state()]);
        self::assertFalse($this->till->qrPayments->settle($qr->payment, $this->session, $this->at));
        self::assertSame([], $this->till->pos->payments);

        $qr->payment->apply(PaymentNotification::of('evt-1', 'pi_'.$qr->payment->id, PaymentEvent::Captured));

        self::assertTrue($this->till->qrPayments->settle($qr->payment, $this->session, $this->at));
        $counted = $this->till->pos->findPayment($qr->payment->id);
        self::assertSame([$this->session->id, 'A-1', 'online', 4_200, 'pi_'.$qr->payment->id, $this->at], [$counted?->session, $counted?->orderNumber, $counted?->method, $counted?->amount->minorUnits, $counted?->approval, $counted?->takenAt]);

        // Polled again, or after the session closed, it is counted once.
        $this->till->sessions->close($this->session->id, Money::of(0, Currency::of('CAD')), 'ada', $this->at);
        self::assertTrue($this->till->qrPayments->settle($qr->payment, $this->session, $this->at->modify('+1 minute')));
        self::assertCount(1, $this->till->pos->paymentsOf($this->session->id));
        self::assertSame($this->at, $this->till->pos->findPayment($qr->payment->id)?->takenAt);
    }

    public function testPartOfASaleIsPaidByQrCode(): void
    {
        $qr = $this->till->qrPayments->present($this->rung(), $this->session, 'online', $this->at, Money::of(1_000, Currency::of('CAD')));

        self::assertSame(1_000, $qr->payment->amount->minorUnits);
    }

    public function testAGatewayWithoutAPageToOpenSeesItsPaymentGivenUp(): void
    {
        $order = $this->rung();

        try {
            $this->till->qrPayments->present($order, $this->session, 'widget', $this->at);
            self::fail('A QR code opens a page.');
        } catch (PosRefused $posRefused) {
            self::assertSame('The gateway of "widget" gives no payment page to show as a QR code.', $posRefused->getMessage());
        }

        $payments = $this->till->paymentStore->forOrder('A-1');
        self::assertCount(1, $payments);
        self::assertSame(PaymentState::Abandoned, $payments[0]->state());
    }

    public function testOnlyTheMethodsDeclaredAreShownAsAQrCode(): void
    {
        $this->expectExceptionObject(PosRefused::notAQrMethod('debit'));

        $this->till->qrPayments->present($this->rung(), $this->session, 'debit', $this->at);
    }

    public function testAPaymentOfAnotherMethodIsNotSettledAsAQrPayment(): void
    {
        $tender = $this->till->registerPayments->cash($this->rung(), $this->session, Money::of(5_000, Currency::of('CAD')), 'ada', $this->at);

        $this->expectExceptionObject(PosRefused::notAQrMethod('cash'));
        $this->till->qrPayments->settle($tender->payment, $this->session, $this->at);
    }

    public function testAClosedSessionShowsNoQrCode(): void
    {
        $order = $this->rung();
        $this->till->sessions->close($this->session->id, Money::of(0, Currency::of('CAD')), 'ada', $this->at);

        $this->expectExceptionObject(PosRefused::sessionClosed($this->session->id));
        $this->till->qrPayments->present($order, $this->session, 'online', $this->at);
    }

    public function testACapturedPaymentIsNotCountedInAClosedSession(): void
    {
        $qr = $this->till->qrPayments->present($this->rung(), $this->session, 'online', $this->at);
        $qr->payment->apply(PaymentNotification::of('evt-1', 'pi_'.$qr->payment->id, PaymentEvent::Captured));

        $this->till->sessions->close($this->session->id, Money::of(0, Currency::of('CAD')), 'ada', $this->at);

        try {
            $this->till->qrPayments->settle($qr->payment, $this->session, $this->at);
            self::fail('A closed session counts nothing more.');
        } catch (PosRefused $posRefused) {
            self::assertSame(PosRefused::sessionClosed($this->session->id)->getMessage(), $posRefused->getMessage());
        }

        self::assertSame([], $this->till->pos->payments);
    }

    private function rung(): Order
    {
        $order = $this->till->cart(['GAME' => 1]);
        $this->till->checkout->ring($order, $this->session, 'ada', $this->at);

        return $order;
    }
}
