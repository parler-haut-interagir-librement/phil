<?php

declare(strict_types=1);

namespace Phil\CommercePosBundle\Application;

use DateTimeImmutable;
use Phil\CommerceBundle\Application\OrderLifecycle;
use Phil\CommerceBundle\Application\OrderModifier;
use Phil\CommerceBundle\Domain\Adjustment\AdjustmentType;
use Phil\CommerceBundle\Domain\Model\Order;
use Phil\CommerceBundle\Domain\Order\CartIssueKind;
use Phil\CommerceBundle\Domain\Order\OrderState;
use Phil\CommerceBundle\Domain\Repository\OrderRepository;
use Phil\CommerceBundle\Domain\ValueObject\Adjustment;
use Phil\CommerceBundle\Domain\ValueObject\OrderLine;
use Phil\CommerceBundle\Domain\ValueObject\SellableReference;
use Phil\CommercePosBundle\Application\Contract\ReferencePrices;
use Phil\CommercePosBundle\Domain\Exception\PosRefused;
use Phil\CommercePosBundle\Domain\Model\CashSession;
use Phil\CommercePosBundle\Domain\Model\HeldSale;
use Phil\CommercePosBundle\Domain\Model\RegisterSale;
use Phil\CommercePosBundle\Domain\Model\SalePreset;
use Phil\CommercePosBundle\Domain\Repository\RegisterSaleRepository;
use Phil\CommercePosBundle\Domain\ValueObject\RegisterPerson;
use Phil\Ddd\Exception\InvalidValue;
use Phil\Money\Money;

/**
 * The cart at the register: parked and picked up again, tipped, and rung up in the session.
 *
 * The cart itself is the core's order, built with its `OrderModifier`; the register adds what only a till does.
 */
final readonly class RegisterCheckout
{
    private const int PARTS = 1_000_000;

    public function __construct(
        private OrderModifier $modifier,
        private OrderRepository $orders,
        private Registers $registers,
        private RegisterSaleRepository $sales,
        private SaleTaxZones $taxZones,
        private string $tipLabel,
        private ?ReferencePrices $referencePrices = null,
        private ?OrderLifecycle $lifecycle = null,
    ) {
    }

    /**
     * Prices a cart as the session sells, taxes included in the prices or added to them, in its tax zone, and recomputes
     * it: the cashier starts each cart of the session with it, before the customer sees a total. The zone of the session
     * or of its register replaces the cart's; their channel's only fills in a cart without one.
     */
    public function start(Order $order, CashSession $session): void
    {
        $this->checkCart($order);

        if (!$session->isOpen()) {
            throw PosRefused::sessionClosed($session->id);
        }

        $order->changeTaxZone($this->taxZones->ofTill($session) ?? $order->taxZone() ?? $this->taxZones->of($session));
        $this->modifier->changeTaxIncluded($order, $session->taxIncluded);
    }

    /**
     * Parks a stored cart at a register under a label.
     */
    public function hold(Order $order, string $register, string $label, string $by, DateTimeImmutable $at): HeldSale
    {
        $this->checkCart($order);
        $held = HeldSale::of($order->number, $this->registers->get($register), $label, $by, $at);
        $this->sales->hold($held);

        return $held;
    }

    /**
     * Picks a held cart up again at a register: the one that held it, or the main register of its location — a sale a
     * seller started on a phone, finished at the counter. It takes the network: the server holds the cart.
     */
    public function resume(string $orderNumber, string $register): Order
    {
        $held = $this->sales->findHeld($orderNumber) ?? throw PosRefused::notHeld($orderNumber);
        $till = $this->registers->get($register);

        if ($held->register !== $till->code) {
            $origin = $this->registers->get($held->register);

            if (!$till->isMain() || $origin->location() !== $till->location()) {
                throw PosRefused::notResumableHere($orderNumber, $till->code);
            }
        }

        $order = $this->orders->find($orderNumber) ?? throw PosRefused::notHeld($orderNumber);
        $this->sales->release($held);

        return $order;
    }

    /**
     * @return list<HeldSale>
     */
    public function held(string $register): array
    {
        return $this->sales->heldAt($register);
    }

    /**
     * Sets the tip, replacing any other; zero removes it.
     */
    public function tip(Order $order, Money $amount): void
    {
        $this->checkCart($order);

        if ($amount->isNegative()) {
            throw InvalidValue::because('A tip is zero or more.');
        }

        $order->replaceAdjustments(AdjustmentType::Tip, $amount->isZero() ? [] : [Adjustment::of(AdjustmentType::Tip, $this->tipLabel, $amount)]);
    }

    /**
     * Sets the tip as a share of the items, before taxes, in parts per million: 150 000 for 15 %. When the prices
     * include the taxes, the share is of the items less those taxes.
     */
    public function tipShare(Order $order, int $share): Money
    {
        if ($share < 0 || $share > self::PARTS) {
            throw InvalidValue::because(\sprintf('A tip is 0 to 1000000 parts per million of the items; %d is refused.', $share));
        }

        $items = $order->itemsTotal()->subtract($order->includedTax());
        $tip = Money::of(intdiv($items->minorUnits * $share + self::PARTS / 2, self::PARTS), $items->currency);
        $this->tip($order, $tip);

        return $tip;
    }

    /**
     * Places the cart as a sale of the session: the core recomputes it one last time, the tip kept. A cart sold under a
     * preset that identifies the customer is rung up once it has one. What the prices struck through took off is kept
     * with the sale, read from the lines as placed.
     */
    public function ring(Order $order, CashSession $session, string $by, DateTimeImmutable $at, ?SalePreset $preset = null): RegisterSale
    {
        $this->checkSale($order, $session);
        RegisterPerson::checked($by);

        if ($preset instanceof SalePreset && $preset->identifiesCustomer() && null === $order->customer()) {
            throw PosRefused::customerRequired($order->number);
        }

        $this->modifier->place($order, $at);

        return $this->record($order, $session, $by, $at, $preset);
    }

    /**
     * Places a cart whose goods the customer already paid for and took, as `ring()` does but for the stock: a line it
     * no longer covers is sold all the same.
     *
     * @return array<string, int> the lines the stock did not cover: the value of each reference → the units sold
     */
    public function ringAlreadySold(Order $order, CashSession $session, string $by, DateTimeImmutable $at): array
    {
        $this->checkSale($order, $session);
        RegisterPerson::checked($by);
        $short = [];

        foreach ($this->modifier->review($order, $at) as $issue) {
            $line = $issue->line instanceof SellableReference ? $order->line($issue->line) : null;

            // The modifier has just added the lines, which it refuses for what is not sold: only the stock is left.
            if (CartIssueKind::Unavailable === $issue->kind && $line instanceof OrderLine) {
                $short[$line->reference->value()] = $line->quantity;
                $order->resolve($issue->kind, $line->reference);
            }
        }

        // `OrderModifier::place()` would review the stock again.
        if ($this->lifecycle instanceof OrderLifecycle) {
            $this->lifecycle->place($order, $at);
        } else {
            $order->place($at);
        }

        $this->record($order, $session, $by, $at);

        return $short;
    }

    private function checkSale(Order $order, CashSession $session): void
    {
        $this->checkCart($order);

        if (!$session->isOpen()) {
            throw PosRefused::sessionClosed($session->id);
        }

        if ($order->taxIncluded() !== $session->taxIncluded) {
            throw PosRefused::taxModeDiffers($order->number, $session->id);
        }
    }

    private function record(Order $order, CashSession $session, string $by, DateTimeImmutable $at, ?SalePreset $preset = null): RegisterSale
    {
        $sale = RegisterSale::of($order->number, $session, $by, $at, $order->adjustmentsTotal(AdjustmentType::Tip), $preset?->code, $this->savings($order));
        $this->sales->addSale($sale);

        return $sale;
    }

    /**
     * The saving is kept apart from the order: the core taxes each line after all its promotions, neutral ones included.
     */
    private function savings(Order $order): Money
    {
        $savings = Money::zero($order->currency);

        if (!$this->referencePrices instanceof ReferencePrices) {
            return $savings;
        }

        foreach ($order->lines() as $line) {
            $reference = $this->referencePrices->referenceUnitPrice($line, $order);

            // A price in another currency, or not above the line's, strikes nothing through.
            if ($reference instanceof Money && $reference->currency->equals($line->unitPrice->currency) && $reference->isGreaterThan($line->unitPrice)) {
                $savings = $savings->add($reference->subtract($line->unitPrice)->multiply($line->quantity));
            }
        }

        return $savings;
    }

    private function checkCart(Order $order): void
    {
        if (OrderState::Cart !== $order->state()) {
            throw PosRefused::notACart($order->number);
        }
    }
}
