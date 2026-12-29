<?php

declare(strict_types=1);

namespace Phil\CommerceBundle\Domain\Model;

use DateTimeImmutable;
use Doctrine\ORM\Mapping as ORM;
use Phil\CommerceBundle\Domain\Exception\PaymentRefused;
use Phil\CommerceBundle\Domain\Payment\PaymentEvent;
use Phil\CommerceBundle\Domain\Payment\PaymentState;
use Phil\CommerceBundle\Domain\ValueObject\PaymentNotification;
use Phil\CommerceBundle\Domain\ValueObject\PaymentStart;
use Phil\CommerceBundle\Domain\ValueObject\SavedPaymentMethod;
use Phil\Ddd\Exception\InvalidValue;
use Phil\Money\Currency;
use Phil\Money\Exception\CurrencyMismatch;
use Phil\Money\Money;
use Symfony\Component\Uid\Uuid;

/**
 * One payment of an order, through one method, named by a time-ordered UUID: an amount the server computed from the order, and the state its
 * processor's notifications move. An order may have several, for a split payment.
 *
 * A payment **authorized, then captured for less** holds only what was captured: its amount is lowered to it, so that
 * the rest, released by the processor, no longer counts towards the order; what was authorized stays readable.
 *
 * **The state moves only by a notification its gateway has verified**, never by the buyer's return to the store,
 * and **each notification applies once**: its id is kept, so a replay changes nothing. A partial refund keeps
 * the payment completed; the last one makes it refunded.
 *
 * An **offline payment** — a cheque, a bank transfer, cash handed over later — is declared without a gateway: it
 * waits as processing until someone of the store confirms the money came in, or cancels it; its refunds are recorded
 * by hand too, since no processor sends them.
 *
 * A payment **charged without the buyer** is stored before its processor is asked, under the application's key of the
 * charge, and stays new until the processor's answer or notification is stored: the money may have been taken, so it is
 * taken up again, never abandoned.
 */
#[ORM\Entity]
#[ORM\Table(name: 'phil_commerce_payment')]
#[ORM\Index(columns: ['order_number'])]
#[ORM\UniqueConstraint(columns: ['method', 'external_reference'])]
#[ORM\UniqueConstraint(columns: ['order_number', 'charge_key'])]
final class Payment
{
    public Money $amount {
        get => Money::of($this->amountMinorUnits, Currency::of($this->currencyCode));
    }

    /** What the processor authorized: the amount, unless a capture took less. */
    public Money $authorized {
        get => Money::of($this->authorizedMinorUnits ?? $this->amountMinorUnits, Currency::of($this->currencyCode));
    }

    public Money $refunded {
        get => Money::of($this->refundedMinorUnits, Currency::of($this->currencyCode));
    }

    #[ORM\Column(name: 'amount', type: 'bigint')]
    private int $amountMinorUnits;

    #[ORM\Column(name: 'authorized', type: 'bigint', nullable: true)]
    private ?int $authorizedMinorUnits = null;

    #[ORM\Column(name: 'refunded', type: 'bigint')]
    private int $refundedMinorUnits = 0;

    #[ORM\Column(name: 'currency', length: 3, options: ['fixed' => true])]
    private string $currencyCode;

    #[ORM\Column(name: 'state', length: 16, enumType: PaymentState::class)]
    private PaymentState $state = PaymentState::New;

    #[ORM\Column(name: 'external_reference', length: 255, nullable: true)]
    private ?string $externalReference = null;

    /** @var list<string> the ids of the notifications already applied */
    #[ORM\Column(name: 'applied_notifications', type: 'json')]
    private array $appliedNotifications = [];

    #[ORM\Column(name: 'offline', type: 'boolean', options: ['default' => false])]
    private bool $offline = false;

    #[ORM\Column(name: 'charge_key', length: 255, nullable: true)]
    private ?string $chargeKey = null;

    /** Kept while the charge waits only, so that it is asked again with the same request. */
    #[ORM\Column(name: 'saved_customer', length: 255, nullable: true)]
    private ?string $savedCustomer = null;

    #[ORM\Column(name: 'saved_method', length: 255, nullable: true)]
    private ?string $savedMethod = null;

    #[ORM\Version]
    #[ORM\Column(name: 'version', type: 'integer')]
    private int $version = 1;

    private function __construct(
        #[ORM\Id]
        #[ORM\Column(name: 'id', length: 36, options: ['fixed' => true])]
        public readonly string $id,
        #[ORM\Column(name: 'order_number', length: 64)]
        public readonly string $orderNumber,
        #[ORM\Column(name: 'method', length: 32)]
        public readonly string $method,
        Money $amount,
        #[ORM\Column(name: 'created_at', type: 'datetime_utc_immutable')]
        public readonly DateTimeImmutable $createdAt,
    ) {
        $this->amountMinorUnits = $amount->minorUnits;
        $this->currencyCode = $amount->currency->code;
    }

    /**
     * A new payment of an amount of a placed order; `Payments::start()` checks the order and the amount.
     */
    public static function create(Order $order, string $method, Money $amount, DateTimeImmutable $at): self
    {
        if (1 !== preg_match('/^[a-z][a-z0-9_]{0,31}$/D', $method)) {
            throw InvalidValue::because(\sprintf('"%s" is not a payment method: up to 32 lowercase letters, digits or "_", starting with a letter.', $method));
        }

        if (!$amount->currency->equals($order->currency)) {
            throw CurrencyMismatch::between($order->currency, $amount->currency);
        }

        return new self(Uuid::v7()->toRfc4122(), $order->number, $method, $amount, $at);
    }

    /**
     * A payment declared offline, for an amount of a placed order: it waits as processing, named `offline:<id>`,
     * until the money comes in. `Payments::declareOffline()` checks the order, the method and the amount.
     */
    public static function declareOffline(Order $order, string $method, Money $amount, DateTimeImmutable $at): self
    {
        $payment = self::create($order, $method, $amount, $at);
        $payment->offline = true;
        $payment->externalReference = 'offline:'.$payment->id;
        $payment->state = PaymentState::Processing;

        return $payment;
    }

    /**
     * A payment to charge without the buyer, not asked of the processor yet. `Payments::prepareOffSessionCharge()`
     * checks the order and the amount.
     *
     * @param string $chargeKey the application's key of the charge, which an order holds once
     */
    public static function createOffSession(Order $order, SavedPaymentMethod $saved, string $chargeKey, Money $amount, DateTimeImmutable $at): self
    {
        if (1 !== preg_match('/^[\x21-\x7E]{1,255}$/D', $chargeKey)) {
            throw InvalidValue::because('The key of a charge is 1 to 255 visible ASCII characters.');
        }

        $payment = self::create($order, $saved->method, $amount, $at);
        $payment->chargeKey = $chargeKey;
        $payment->savedCustomer = $saved->customerReference;
        $payment->savedMethod = $saved->methodReference;

        return $payment;
    }

    /**
     * The application's key of a charge without the buyer; null for any other payment.
     */
    public function chargeKey(): ?string
    {
        return $this->chargeKey;
    }

    /**
     * Whether the outcome of a charge without the buyer is unknown: not asked, or asked and its answer lost.
     */
    public function awaitsCharge(): bool
    {
        return null !== $this->chargeKey && PaymentState::New === $this->state;
    }

    /**
     * The saved method to charge, while the charge waits; forgotten afterwards.
     */
    public function savedMethod(): ?SavedPaymentMethod
    {
        return null !== $this->savedCustomer && null !== $this->savedMethod ? SavedPaymentMethod::of($this->method, $this->savedCustomer, $this->savedMethod) : null;
    }

    /**
     * A verified notification names a charge whose answer was lost: its reference is the payment's from now on.
     */
    public function recognize(string $externalReference): void
    {
        if (!$this->awaitsCharge()) {
            throw PaymentRefused::alreadyStarted($this->id);
        }

        $this->externalReference = $externalReference;
    }

    /**
     * The processor refused the charge and took nothing: it fails at once, since no notification will say so.
     */
    public function refuseCharge(): void
    {
        if (!$this->awaitsCharge()) {
            throw PaymentRefused::alreadyStarted($this->id);
        }

        $this->state = PaymentState::Failed;
        $this->forgetSavedMethod();
    }

    public function isOffline(): bool
    {
        return $this->offline;
    }

    /**
     * Someone of the store confirms that the money of an offline payment came in.
     */
    public function confirmReceived(): void
    {
        $this->checkOffline(PaymentState::Processing, 'confirmed');
        $this->state = PaymentState::Completed;
    }

    /**
     * Gives up an offline payment whose money never came: it no longer holds its share of the order.
     */
    public function cancelOffline(): void
    {
        $this->checkOffline(PaymentState::Processing, 'cancelled');
        $this->state = PaymentState::Cancelled;
    }

    /**
     * Records money handed back for an offline payment, as no processor will say so. Asked again under the same
     * idempotency key, it was recorded already and nothing changes.
     */
    public function recordOfflineRefund(Money $amount, ?string $idempotencyKey = null): void
    {
        if (null !== $idempotencyKey && $this->hasApplied($idempotencyKey)) {
            return;
        }

        $this->checkOffline(PaymentState::Completed, 'refunded');

        if (!$amount->currency->equals($this->amount->currency)) {
            throw PaymentRefused::currency($this->id, $this->amount->currency->code, $amount->currency->code);
        }

        $refundable = $this->refundable();

        if (!$amount->isPositive() || $amount->isGreaterThan($refundable)) {
            throw PaymentRefused::amount('A refund', $amount->toDecimal().' '.$amount->currency->code, $refundable->toDecimal().' '.$refundable->currency->code);
        }

        $this->refundedMinorUnits += $amount->minorUnits;

        if (null !== $idempotencyKey) {
            $this->appliedNotifications[] = $idempotencyKey;
        }

        if ($amount->equals($refundable)) {
            $this->state = PaymentState::Refunded;
        }
    }

    public function state(): PaymentState
    {
        return $this->state;
    }

    public function externalReference(): ?string
    {
        return $this->externalReference;
    }

    public function version(): int
    {
        return $this->version;
    }

    /**
     * What is left to refund: the amount captured less what went back.
     */
    public function refundable(): Money
    {
        return $this->amount->subtract($this->refunded);
    }

    /**
     * Whether the payment still holds, or may still hold, money towards its order.
     */
    public function counts(): bool
    {
        return \in_array($this->state, [PaymentState::New, PaymentState::Processing, PaymentState::Authorized, PaymentState::Completed, PaymentState::Disputed], true);
    }

    /**
     * Whether the money was ever captured, whatever happened to it since.
     */
    public function wasCaptured(): bool
    {
        return \in_array($this->state, [PaymentState::Completed, PaymentState::Refunded, PaymentState::Disputed, PaymentState::ChargedBack], true);
    }

    /**
     * The processor took the payment: its reference names the payment in every notification to come.
     */
    public function handOver(PaymentStart $start): void
    {
        if (PaymentState::New !== $this->state) {
            throw PaymentRefused::alreadyStarted($this->id);
        }

        $this->externalReference = $start->externalReference;
        $this->state = PaymentState::Processing;
        $this->forgetSavedMethod();
    }

    /**
     * Gives the payment up before its processor settled it, so that it no longer holds its share of the order: the
     * buyer left, or no notification came in time. A notification that comes later still applies. A charge without the
     * buyer whose outcome is unknown is refused: it may have taken the money.
     */
    public function abandon(): void
    {
        if ($this->awaitsCharge()) {
            throw PaymentRefused::awaitsCharge($this->id);
        }

        if (!\in_array($this->state, [PaymentState::New, PaymentState::Processing], true)) {
            throw PaymentRefused::notAbandonable($this->id, $this->state);
        }

        $this->state = PaymentState::Abandoned;
    }

    /**
     * Whether a notification of this id was applied: a gateway that is its own processor applies a refund under its
     * idempotency key, so that the key tells whether the refund was made.
     */
    public function hasApplied(string $notificationId): bool
    {
        return \in_array($notificationId, $this->appliedNotifications, true);
    }

    /**
     * Applies a verified notification of the processor; `false` when it was already applied.
     */
    public function apply(PaymentNotification $notification): bool
    {
        if ($this->hasApplied($notification->id)) {
            return false;
        }

        $this->state = match ($notification->event) {
            PaymentEvent::Processing => $this->from([PaymentState::New], PaymentState::Processing, $notification),
            PaymentEvent::Authorized => $this->from([PaymentState::New, PaymentState::Processing, PaymentState::Abandoned], PaymentState::Authorized, $notification),
            PaymentEvent::Captured => $this->capture($notification),
            PaymentEvent::Failed => $this->from([PaymentState::New, PaymentState::Processing, PaymentState::Authorized, PaymentState::Abandoned], PaymentState::Failed, $notification),
            PaymentEvent::Cancelled => $this->from([PaymentState::New, PaymentState::Processing, PaymentState::Authorized, PaymentState::Abandoned], PaymentState::Cancelled, $notification),
            PaymentEvent::Refunded => $this->refund($notification),
            PaymentEvent::DisputeOpened => $this->from([PaymentState::Completed], PaymentState::Disputed, $notification),
            PaymentEvent::DisputeWon => $this->from([PaymentState::Disputed], PaymentState::Completed, $notification),
            PaymentEvent::DisputeLost => $this->from([PaymentState::Disputed], PaymentState::ChargedBack, $notification),
            // An ignored notification names no payment: whatever state the payment is in, it does not apply.
            PaymentEvent::Ignored => $this->from([], $this->state, $notification),
        };

        $this->appliedNotifications[] = $notification->id;
        $this->forgetSavedMethod();

        return true;
    }

    private function forgetSavedMethod(): void
    {
        $this->savedCustomer = null;
        $this->savedMethod = null;
    }

    private function checkOffline(PaymentState $from, string $what): void
    {
        if (!$this->offline || $from !== $this->state) {
            throw PaymentRefused::offline($this->id, $this->state, $what);
        }
    }

    /**
     * @param list<PaymentState> $from
     */
    private function from(array $from, PaymentState $to, PaymentNotification $notification): PaymentState
    {
        if (!\in_array($this->state, $from, true)) {
            throw PaymentRefused::event($this->id, $this->state, $notification->event);
        }

        return $to;
    }

    private function capture(PaymentNotification $notification): PaymentState
    {
        $completed = $this->from([PaymentState::New, PaymentState::Processing, PaymentState::Authorized, PaymentState::Abandoned], PaymentState::Completed, $notification);
        $captured = $notification->amount;

        if (!$captured instanceof Money) {
            return $completed;
        }

        if (!$captured->currency->equals($this->amount->currency)) {
            throw PaymentRefused::currency($this->id, $this->amount->currency->code, $captured->currency->code);
        }

        if (!$captured->isPositive() || $captured->isGreaterThan($this->amount)) {
            throw PaymentRefused::amount('A capture', $captured->toDecimal().' '.$captured->currency->code, $this->amount->toDecimal().' '.$this->amount->currency->code);
        }

        $this->authorizedMinorUnits = $this->amountMinorUnits;
        $this->amountMinorUnits = $captured->minorUnits;

        return $completed;
    }

    private function refund(PaymentNotification $notification): PaymentState
    {
        $this->from([PaymentState::Completed], PaymentState::Completed, $notification);
        // A refund notification always carries its amount; zero would be refused below like any amount it cannot be.
        $amount = $notification->amount ?? Money::zero($this->amount->currency);

        if (!$amount->currency->equals($this->amount->currency)) {
            throw PaymentRefused::currency($this->id, $this->amount->currency->code, $amount->currency->code);
        }

        $refundable = $this->refundable();

        if (!$amount->isPositive() || $amount->isGreaterThan($refundable)) {
            throw PaymentRefused::amount('A refund', $amount->toDecimal().' '.$amount->currency->code, $refundable->toDecimal().' '.$refundable->currency->code);
        }

        $this->refundedMinorUnits += $amount->minorUnits;

        return $amount->equals($refundable) ? PaymentState::Refunded : PaymentState::Completed;
    }
}
