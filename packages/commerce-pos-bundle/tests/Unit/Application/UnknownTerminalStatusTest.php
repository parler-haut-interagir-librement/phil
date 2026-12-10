<?php

declare(strict_types=1);

namespace Phil\CommercePosBundle\Tests\Unit\Application;

use DateTimeImmutable;
use Override;
use Phil\CommerceBundle\Application\NotificationOutcome;
use Phil\CommerceBundle\Domain\Exception\InvalidNotification;
use Phil\CommerceBundle\Domain\Model\Payment;
use Phil\CommerceBundle\Domain\Payment\PaymentEvent;
use Phil\CommerceBundle\Domain\Payment\PaymentState;
use Phil\CommercePosBundle\Application\TerminalPayments;
use Phil\CommercePosBundle\Domain\Exception\PosRefused;
use Phil\CommercePosBundle\Domain\Exception\UnknownTerminalStatus;
use Phil\CommercePosBundle\Domain\Model\CashSession;
use Phil\CommercePosBundle\Domain\Model\TerminalPayment;
use Phil\CommercePosBundle\Tests\Unit\Support\Till;
use Phil\Money\Currency;
use Phil\Money\Money;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * A terminal's status the adapter does not know sets its payment aside for review, apart from the payments still
 * waiting for their first word.
 */
#[CoversClass(TerminalPayments::class)]
#[CoversClass(TerminalPayment::class)]
#[CoversClass(UnknownTerminalStatus::class)]
final class UnknownTerminalStatusTest extends TestCase
{
    private Till $till;

    private DateTimeImmutable $at;

    private CashSession $session;

    #[Override]
    protected function setUp(): void
    {
        $this->till = new Till();
        $this->at = new DateTimeImmutable('2026-11-24 14:00:00');
        $this->till->registers->addTerminal('t1', 'front', 'fake', 'tmr_FRONT', 'Counter reader');
        $this->session = $this->till->sessions->open('front', 'ada', $this->cad(0), $this->at);
    }

    public function testOnlyThePaymentWithAnUnusualStatusIsToBeChecked(): void
    {
        $new = $this->charge('A-1');
        $unusual = $this->charge('A-2');
        [$payload, $headers] = $this->till->terminal->notification('evt-1', $unusual->id, 'requires_reconciliation');

        $result = $this->till->terminalPayments->notify($payload, $headers, $this->at);

        self::assertSame([NotificationOutcome::Refused, null], $result);
        self::assertSame([4_200, 4_200, PaymentState::Processing, PaymentState::Processing], [$new->amount->minorUnits, $unusual->amount->minorUnits, $new->state(), $unusual->state()]);
        $flagged = $this->till->pos->terminalPayments[$unusual->id];
        self::assertSame([true, 'requires_reconciliation', $this->at, false], [$flagged->needsReview(), $flagged->unknownStatus(), $flagged->unknownStatusAt(), $flagged->isCounted()]);
        self::assertFalse($this->till->pos->terminalPayments[$new->id]->needsReview());
        self::assertSame([$flagged], $this->till->terminalPayments->toReview($this->session->id));
        self::assertSame([$flagged], $this->till->sessions->report($this->session->id)->toReview);
        self::assertSame([], $this->till->sessions->report($this->session->id)->byMethod);
    }

    public function testAReplayKeepsTheMomentTheStatusFirstCame(): void
    {
        $payment = $this->charge('A-1');
        [$payload, $headers] = $this->till->terminal->notification('evt-1', $payment->id, 'pending_review');
        $this->till->terminalPayments->notify($payload, $headers, $this->at);

        $this->till->terminalPayments->notify($payload, $headers, $this->at->modify('+1 hour'));

        self::assertSame($this->at, $this->till->pos->terminalPayments[$payment->id]->unknownStatusAt());

        [$payload, $headers] = $this->till->terminal->notification('evt-2', $payment->id, 'on_hold');
        $this->till->terminalPayments->notify($payload, $headers, $this->at->modify('+2 hours'));

        $presented = $this->till->pos->terminalPayments[$payment->id];
        self::assertSame(['on_hold', '2026-11-24 16:00:00'], [$presented->unknownStatus(), $presented->unknownStatusAt()?->format('Y-m-d H:i:s')]);
    }

    public function testAKnownStatusThatSettlesThePaymentTakesItOffTheList(): void
    {
        $payment = $this->charge('A-1');
        [$payload, $headers] = $this->till->terminal->notification('evt-1', $payment->id, 'pending_review');
        $this->till->terminalPayments->notify($payload, $headers, $this->at);
        [$payload, $headers] = $this->till->terminal->notification('evt-2', $payment->id, PaymentEvent::Captured);

        [$outcome] = $this->till->terminalPayments->notify($payload, $headers, $this->at);

        $presented = $this->till->pos->terminalPayments[$payment->id];
        self::assertSame([NotificationOutcome::Applied, false, true, 'pending_review'], [$outcome, $presented->needsReview(), $presented->isCounted(), $presented->unknownStatus()]);
        self::assertSame([], $this->till->terminalPayments->toReview($this->session->id));
    }

    public function testAStatusThatDoesNotMoveThePaymentLeavesItOnTheList(): void
    {
        $payment = $this->charge('A-1');
        [$payload, $headers] = $this->till->terminal->notification('evt-1', $payment->id, PaymentEvent::Captured);
        $this->till->terminalPayments->notify($payload, $headers, $this->at);
        [$payload, $headers] = $this->till->terminal->notification('evt-2', $payment->id, 'pending_review');
        $this->till->terminalPayments->notify($payload, $headers, $this->at);

        foreach ([['evt-1', PaymentEvent::Captured, NotificationOutcome::AlreadyApplied], ['evt-3', PaymentEvent::Authorized, NotificationOutcome::Refused]] as [$id, $event, $expected]) {
            [$payload, $headers] = $this->till->terminal->notification($id, $payment->id, $event);
            [$outcome] = $this->till->terminalPayments->notify($payload, $headers, $this->at);

            self::assertSame($expected, $outcome);
            self::assertTrue($this->till->pos->terminalPayments[$payment->id]->needsReview());
        }
    }

    public function testSomeoneWhoCheckedWithTheProcessorTakesItOffTheList(): void
    {
        $payment = $this->charge('A-1');
        [$payload, $headers] = $this->till->terminal->notification('evt-1', $payment->id, 'pending_review');
        $this->till->terminalPayments->notify($payload, $headers, $this->at);

        $this->till->terminalPayments->resolveReview($payment->id);

        self::assertSame([], $this->till->terminalPayments->toReview($this->session->id));

        $this->expectException(PosRefused::class);
        $this->expectExceptionMessageIsOrContains('unknown');

        $this->till->terminalPayments->resolveReview('unknown');
    }

    public function testAnUnknownStatusForAPaymentNobodyPresentedIsSaidSo(): void
    {
        [$payload, $headers] = $this->till->terminal->notification('evt-1', 'nobody', 'pending_review');

        self::assertSame([NotificationOutcome::UnknownPayment, null], $this->till->terminalPayments->notify($payload, $headers, $this->at));
        self::assertSame([], $this->till->pos->terminalPayments);
    }

    public function testTheListIsTheSessionsOldestFirst(): void
    {
        $later = $this->charge('A-1', $this->at->modify('+5 minutes'));
        $earlier = $this->charge('A-2');
        $this->till->registers->create('booth', 'Booth', Currency::of('CAD'));
        $this->till->registers->addTerminal('t2', 'booth', 'fake', 'tmr_BOOTH', 'Booth reader', pinEntry: false);

        $other = $this->till->sessions->open('booth', 'bob', $this->cad(0), $this->at);
        $elsewhere = $this->charge('A-3', $this->at, $other, 't2');

        foreach ([$later, $earlier, $elsewhere] as $index => $payment) {
            [$payload, $headers] = $this->till->terminal->notification('evt-'.$index, $payment->id, 'pending_review');
            $this->till->terminalPayments->notify($payload, $headers, $this->at);
        }

        self::assertSame([$earlier->id, $later->id], array_map(static fn (TerminalPayment $presented): string => $presented->payment, $this->till->terminalPayments->toReview($this->session->id)));
        self::assertSame([$elsewhere->id], array_map(static fn (TerminalPayment $presented): string => $presented->payment, $this->till->terminalPayments->toReview($other->id)));
    }

    /**
     * @return iterable<string, array{string, string, string}>
     */
    public static function unreadable(): iterable
    {
        yield 'status too long' => ['n', 'p', str_repeat('s', 65)];
        yield 'status blank' => ['n', 'p', ''];
        yield 'status not visible' => ['n', 'p', "on\x7Fhold"];
        yield 'status and a newline' => ['n', 'p', "on_hold\n"];
        yield 'notification blank' => ['', 'p', 's'];
        yield 'notification too long' => [str_repeat('n', 256), 'p', 's'];
        yield 'payment blank' => ['n', '', 's'];
        yield 'payment too long' => ['n', str_repeat('p', 256), 's'];
    }

    #[DataProvider('unreadable')]
    public function testAnUnknownStatusIsReadable(string $notification, string $payment, string $status): void
    {
        $this->expectException(InvalidNotification::class);
        $this->expectExceptionMessageIsOrContains('An unknown terminal status names its notification and its payment in 1 to 255 visible ASCII characters, and itself in 1 to 64.');

        UnknownTerminalStatus::of($notification, $payment, $status);
    }

    public function testTheLongestUnknownStatusIsKept(): void
    {
        $unknown = UnknownTerminalStatus::of(str_repeat('n', 255), str_repeat('p', 255), str_repeat('s', 64));

        self::assertSame([255, 255, 64], [\strlen($unknown->notification), \strlen($unknown->payment), \strlen($unknown->status)]);
        self::assertSame('The terminal notification n gives the payment p the unknown status "s".', UnknownTerminalStatus::of('n', 'p', 's')->getMessage());
    }

    private function charge(string $number, ?DateTimeImmutable $at = null, ?CashSession $session = null, string $terminal = 't1'): Payment
    {
        $session ??= $this->session;
        $order = $this->till->cart(['GAME' => 1], $number);
        $this->till->checkout->ring($order, $session, 'ada', $this->at);

        return $this->till->terminalPayments->charge($order, $session, $terminal, $at ?? $this->at);
    }

    private function cad(int $minorUnits): Money
    {
        return Money::of($minorUnits, Currency::of('CAD'));
    }
}
