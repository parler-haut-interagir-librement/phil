<?php

declare(strict_types=1);

namespace Phil\CommerceStorefrontBundle\Application;

use DateTimeImmutable;
use Phil\CommerceBundle\Application\OrderModifier;
use Phil\CommerceBundle\Application\PaymentMethods;
use Phil\CommerceBundle\Application\Payments;
use Phil\CommerceBundle\Domain\Exception\OrderLocked;
use Phil\CommerceBundle\Domain\Model\Order;
use Phil\CommerceBundle\Domain\Order\CartIssueKind;
use Phil\CommerceBundle\Domain\Order\OrderState;
use Phil\CommerceBundle\Domain\ValueObject\CartIssue;
use Phil\CommerceBundle\Domain\ValueObject\PaymentStart;
use Phil\CommerceStorefrontBundle\Application\Contract\CustomerAccounts;
use Phil\CommerceStorefrontBundle\Application\Contract\DeliveryOptionSource;
use Phil\CommerceStorefrontBundle\Application\Contract\OrderStock;
use Phil\CommerceStorefrontBundle\Application\Contract\TaxZones;
use Phil\CommerceStorefrontBundle\Application\Contract\UnitOfWork;
use Phil\CommerceStorefrontBundle\Domain\Exception\ReviewOutdated;
use Phil\CommerceStorefrontBundle\Domain\Exception\StorefrontRefused;
use Phil\CommerceStorefrontBundle\Domain\Model\Checkout;
use Phil\CommerceStorefrontBundle\Domain\Repository\CheckoutRepository;
use Phil\CommerceStorefrontBundle\Domain\ValueObject\DeliveryOption;
use Phil\CommerceStorefrontBundle\Domain\ValueObject\EmailAddress;
use Phil\CommerceStorefrontBundle\Domain\ValueObject\ShippingAddress;
use Phil\Ddd\Exception\DomainError;
use Psr\Clock\ClockInterface;
use RuntimeException;

/**
 * Checkout, step by step: the buyer's details, the delivery, then the placement and the payment.
 *
 * - **A guest's details stay with the order**: the email and shipping addresses are copied into the checkout beside
 *   it, and a customer record is made only when the buyer ticks the box that asks for one.
 * - **Taxes are the core's**: the address sets the order's tax zone, and the core's processors tax it.
 * - **A second submission of the placement does nothing**: the page carries an idempotency key, and the same key on
 *   an order placed already answers with that placement instead of placing it again; it starts the payment only when
 *   the first submission stopped before it did.
 * - **The amount paid is the server's**: the core's `Payments` asks the configured gateway for what is left to pay.
 * - **The cart is reviewed when it is placed**: a price changed, a line no longer sold or a method withdrawn stays on
 *   the cart as the core's issue, committed for the review page to show, and nothing is placed.
 * - **What is placed is what was reviewed**: the review page posts back the fingerprint of what it showed, and an order
 *   that is no longer the same is shown again instead of being placed.
 * - **A delivery no longer offered goes back to its step**: `needsDelivery()` compares the method chosen with what the
 *   source offers now.
 * - **A payment that fails to start leaves the order placed**: the confirmation offers to pay it again.
 */
final readonly class CheckoutFlow
{
    /**
     * How long after the placement a repeated submission may start the payment, in seconds: longer than a processor
     * is waited for, since the payment of a first submission still running is not recorded yet.
     */
    private const int PAYMENT_RESUMED_AFTER = 90;

    /**
     * @param list<string>        $paymentMethods the methods a buyer chooses among, each answered by a `PaymentGateway`
     * @param PaymentMethods|null $accepted       the core's methods accepted now, which leave out a method withdrawn
     */
    public function __construct(
        private CheckoutRepository $checkouts,
        private OrderModifier $modifier,
        private Payments $payments,
        private DeliveryOptionSource $delivery,
        private TaxZones $taxZones,
        private CustomerAccounts $accounts,
        private UnitOfWork $work,
        private ClockInterface $clock,
        private array $paymentMethods = [],
        private ?PaymentMethods $accepted = null,
        private ?OrderStock $stock = null,
    ) {
    }

    public function checkoutOf(ActiveCart $active): ?Checkout
    {
        return $this->checkouts->find($active->order->number);
    }

    /**
     * Records the buyer's details and taxes the order where it goes.
     *
     * @throws StorefrontRefused when the cart is empty or its order no longer a cart
     */
    public function describe(ActiveCart $active, EmailAddress $email, ShippingAddress $address, bool $wantsAccount): Checkout
    {
        $this->refuseUnlessCart($active);
        $now = $this->clock->now();
        $checkout = $this->checkoutOf($active);

        if (!$checkout instanceof Checkout) {
            $checkout = Checkout::start($active->order->number, $now);
            $this->checkouts->add($checkout);
        }

        $checkout->describe($email, $address, $wantsAccount && $this->accounts->registers());
        $active->cart->startCheckout($now);
        $zone = $this->taxZones->zoneOf($address);

        if (null !== $zone) {
            $this->modifier->changeTaxZone($active->order, $zone);
        }

        $this->work->commit();

        return $checkout;
    }

    /**
     * @return list<DeliveryOption>
     */
    public function deliveryOptions(ActiveCart $active): array
    {
        return $this->delivery->for($active->order);
    }

    /**
     * @throws StorefrontRefused when the order cannot choose that method
     */
    public function chooseDelivery(ActiveCart $active, string $code): void
    {
        $this->refuseUnlessCart($active);

        if (!array_any($this->deliveryOptions($active), static fn (DeliveryOption $option): bool => $option->code === $code)) {
            throw StorefrontRefused::because('The order cannot be delivered that way.');
        }

        $this->modifier->chooseDeliveryMethod($active->order, $code);
        $active->cart->touch($this->clock->now());
        $this->work->commit();
    }

    /**
     * Whether the buyer has a delivery to choose before the order is placed: none is chosen while some are offered, or
     * the one chosen is no longer offered, even when nothing else is. Without a source of options, the application
     * handles the delivery itself.
     */
    public function needsDelivery(ActiveCart $active): bool
    {
        $order = $active->order;

        if (OrderState::Cart !== $order->state() || $this->delivery instanceof NoDeliveryOptions) {
            return false;
        }

        $options = $this->deliveryOptions($active);
        $chosen = $order->deliveryMethod();

        if (null === $chosen) {
            return [] !== $options;
        }

        return array_any($order->issues(), static fn (CartIssue $issue): bool => CartIssueKind::DeliveryMethodWithdrawn === $issue->kind)
            || !array_any($options, static fn (DeliveryOption $option): bool => $option->code === $chosen);
    }

    /**
     * The fingerprint of what the review shows, which its form posts back to `place()`; `null` before the details.
     */
    public function fingerprint(ActiveCart $active): ?string
    {
        $checkout = $this->checkoutOf($active);

        return $checkout instanceof Checkout ? ReviewFingerprint::of($active->order, $checkout) : null;
    }

    /**
     * The configured methods the core accepts now.
     *
     * @return list<string>
     */
    public function paymentMethods(): array
    {
        $accepted = $this->accepted;

        if (!$accepted instanceof PaymentMethods) {
            return $this->paymentMethods;
        }

        return array_values(array_filter($this->paymentMethods, $accepted->accepts(...)));
    }

    /**
     * The buyer saw the new prices of their cart: it is placed at them.
     *
     * @throws StorefrontRefused when the order is no longer a cart
     */
    public function acknowledgePriceChanges(ActiveCart $active): void
    {
        $this->refuseUnlessCart($active);
        $active->order->acknowledgePriceChanges();
        $active->cart->touch($this->clock->now());

        $this->work->commit();
    }

    /**
     * Places the order, reserves its stock when a module keeps one, and starts its payment, once per idempotency key.
     *
     * @param string      $reviewed the fingerprint of what the buyer reviewed, as `fingerprint()` gave it to the page
     * @param string|null $customer the customer of the signed-in buyer, if any
     *
     * @throws StorefrontRefused when a step is missing, the method is not offered, or the order was placed under another key
     * @throws OrderLocked       when the review leaves issues on the cart, committed for the review page to show
     * @throws ReviewOutdated    when the order is not the one reviewed; its recomputed state is committed for the review page
     */
    public function place(ActiveCart $active, string $idempotencyKey, string $paymentMethod, string $reviewed, ?string $customer = null): Placement
    {
        Checkout::checkKey($idempotencyKey);
        $checkout = $this->checkoutOf($active);

        if ($checkout instanceof Checkout && $checkout->isPlacedUnder($idempotencyKey)) {
            return $this->resume($active->order, $checkout);
        }

        $this->refuseUnlessCart($active);

        if (!$checkout instanceof Checkout || !$checkout->isDescribed()) {
            throw StorefrontRefused::because('An order is placed once the buyer gave their details.');
        }

        if (!\in_array($paymentMethod, $this->paymentMethods(), true)) {
            throw StorefrontRefused::because('The store does not take that payment method.');
        }

        if ($this->needsDelivery($active)) {
            throw StorefrontRefused::because('An order is placed once its delivery is chosen among those offered.');
        }

        $now = $this->clock->now();
        // Before the review, which would otherwise refuse the order for a method the buyer just replaced.
        $active->order->choosePaymentMethod($paymentMethod);
        // Before the review too, which refuses a reserved sale unless the order names a customer it admits.
        $active->order->assignCustomer($customer);
        $this->checkReviewed($active->order, $checkout, $reviewed, $now);

        $email = $checkout->email();
        $address = $checkout->address();

        if (null === $customer && $checkout->wantsAccount() && $email instanceof EmailAddress && $address instanceof ShippingAddress) {
            $customer = $this->accounts->register($email, $address);
        }

        $active->order->assignCustomer($customer);

        // The placement is committed before the processor is asked: a gateway that fails leaves a placed order to pay.
        $refused = $this->work->transactional(function () use ($active, $checkout, $idempotencyKey, $paymentMethod, $customer, $now): ?OrderLocked {
            $this->stock?->lock($active->order);

            try {
                $this->modifier->place($active->order, $now, $customer);
            } catch (OrderLocked $orderLocked) {
                // Returned, not thrown: the issues left on the cart are committed for the review page.
                return $orderLocked;
            }

            $this->stock?->reserve($active->order, $now);
            $checkout->place($idempotencyKey, $paymentMethod, $now);
            $active->cart->touch($now);

            return null;
        });

        if ($refused instanceof OrderLocked) {
            throw $refused;
        }

        return new Placement($active->order->number, $this->startPayment($active->order, $paymentMethod, $now));
    }

    /**
     * Reviews the order as it would be placed now and compares it with what the buyer saw: a total may change without
     * the cart, when a promotion ends.
     *
     * @throws OrderLocked
     * @throws ReviewOutdated
     */
    private function checkReviewed(Order $order, Checkout $checkout, string $reviewed, DateTimeImmutable $now): void
    {
        $issues = $this->modifier->review($order, $now);

        if ([] === $issues && hash_equals(ReviewFingerprint::of($order, $checkout), $reviewed)) {
            return;
        }

        $this->work->commit();

        throw [] === $issues ? ReviewOutdated::create() : OrderLocked::issues($order->number, $issues);
    }

    /**
     * A repeated submission: its payment is started when the first one stopped between the placement and the payment.
     * An order with nothing to pay starts none: the core refuses it.
     */
    private function resume(Order $order, Checkout $checkout): Placement
    {
        $now = $this->clock->now();
        $placedAt = $checkout->placedAt();
        $method = $checkout->paymentMethod();

        if (OrderState::Placed !== $order->state()
            || [] !== $this->payments->summary($order)->payments
            || !$placedAt instanceof DateTimeImmutable
            || $now->getTimestamp() - $placedAt->getTimestamp() < self::PAYMENT_RESUMED_AFTER
            || !\in_array($method, $this->paymentMethods(), true)
        ) {
            return new Placement($order->number, null, true);
        }

        return new Placement($order->number, $this->startPayment($order, $method, $now), true);
    }

    /**
     * How the payment goes on, or `null` when it could not start: the order stays placed, to pay again.
     */
    private function startPayment(Order $order, string $method, DateTimeImmutable $at): ?PaymentStart
    {
        try {
            [, $start] = $this->payments->start($order, $method, $at);
        } catch (DomainError|RuntimeException) {
            return null;
        }

        $this->work->commit();

        return $start;
    }

    private function refuseUnlessCart(ActiveCart $active): void
    {
        if (OrderState::Cart !== $active->order->state()) {
            throw StorefrontRefused::because('The order is no longer a cart.');
        }

        if ($active->order->isEmpty()) {
            throw StorefrontRefused::because('An empty cart goes to no checkout.');
        }
    }
}
