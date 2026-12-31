<?php

declare(strict_types=1);

namespace Phil\CommerceBundle\Application;

use DateTimeImmutable;
use Phil\CommerceBundle\Application\Contract\SellableStock;
use Phil\CommerceBundle\Application\Port\OrderProcessor;
use Phil\CommerceBundle\Application\Port\SellableAvailability;
use Phil\CommerceBundle\Application\Port\SellableResolver;
use Phil\CommerceBundle\Application\Port\UnitPriceResolver;
use Phil\CommerceBundle\Domain\Exception\InvalidConfiguration;
use Phil\CommerceBundle\Domain\Exception\MethodNotOffered;
use Phil\CommerceBundle\Domain\Exception\NotSoldThere;
use Phil\CommerceBundle\Domain\Exception\OrderLocked;
use Phil\CommerceBundle\Domain\Exception\QuantityRefusal;
use Phil\CommerceBundle\Domain\Exception\QuantityRefused;
use Phil\CommerceBundle\Domain\Exception\UnknownSellable;
use Phil\CommerceBundle\Domain\Model\Order;
use Phil\CommerceBundle\Domain\Order\CartIssueKind;
use Phil\CommerceBundle\Domain\ValueObject\BillingAddress;
use Phil\CommerceBundle\Domain\ValueObject\CartIssue;
use Phil\CommerceBundle\Domain\ValueObject\GiftOptions;
use Phil\CommerceBundle\Domain\ValueObject\LineConfiguration;
use Phil\CommerceBundle\Domain\ValueObject\ManualDiscount;
use Phil\CommerceBundle\Domain\ValueObject\OrderLine;
use Phil\CommerceBundle\Domain\ValueObject\PricingContext;
use Phil\CommerceBundle\Domain\ValueObject\Sellable;
use Phil\CommerceBundle\Domain\ValueObject\SellableReference;
use Phil\Money\Currency;
use Phil\Money\Money;
use Phil\Tax\TaxExemption;

/**
 * Where the modules meet the order: each change asks the sellable resolvers what is sold and the catalogues its
 * options, the channels' selections whether the order's channel sells it, the unit price resolvers at what price,
 * then runs every order processor, so that an order always leaves with its adjustments recomputed.
 *
 * **Prices come from the resolvers, never from the caller**: a form or a request names what to buy and how many,
 * and the server decides what it costs.
 */
final readonly class OrderModifier
{
    /**
     * @param iterable<SellableResolver>     $sellables
     * @param iterable<UnitPriceResolver>    $prices         in the order of their tags
     * @param iterable<OrderProcessor>       $processors     in the order of their tags
     * @param iterable<SellableAvailability> $availabilities the channels' selections: a line is refused unless every one lets an order hold it
     * @param LineOptions                    $options        the options the catalogues declare
     * @param GiftWrapping|null              $giftWrapping   what the store wraps; without it, no wrapping is refused
     * @param OrderLifecycle|null            $lifecycle      the workflow that places a cart; without it, the order places itself
     * @param PaymentMethods|null            $paymentMethods the methods accepted now; without it, the method chosen is not reviewed
     * @param iterable<SellableStock>        $stocks         the stocks a review asks: a line is no longer sold unless every one covers it
     * @param ChannelMethods|null            $channelMethods the methods each channel allows; without it, every channel allows the store's
     */
    public function __construct(
        private iterable $sellables,
        private iterable $prices,
        private iterable $processors,
        private iterable $availabilities = [],
        private LineOptions $options = new LineOptions(),
        private ?GiftWrapping $giftWrapping = null,
        private ?OrderLifecycle $lifecycle = null,
        private ?PaymentMethods $paymentMethods = null,
        private iterable $stocks = [],
        private ?ChannelMethods $channelMethods = null,
    ) {
    }

    /**
     * Adds the sellable with its option values, checked by the options its catalogue declares: the same values as a
     * line already in the order add to it, other values make another line.
     *
     * @throws UnknownSellable      when no catalogue sells it
     * @throws NotSoldThere         when the channel of the order does not sell it
     * @throws InvalidConfiguration when the options refuse the configuration
     * @throws QuantityRefusal      when the order would hold more units of the sellable than it may, or a resolver refuses the quantity
     */
    public function add(Order $order, SellableReference $reference, int $quantity, PricingContext $context, ?LineConfiguration $configuration = null): OrderLine
    {
        $sellable = $this->sellable($reference, $order->currency);
        $this->checkSoldThrough($reference, $order->channel());
        $configuration = $sellable->options->check($configuration ?? LineConfiguration::none());
        $this->checkQuantity($order, $sellable, $quantity);
        $line = $order->line($sellable->reference->configuredBy($configuration));
        $total = $line instanceof OrderLine ? $line->quantity + $quantity : $quantity;

        $added = $order->add($sellable, $quantity, $this->unitPrice($sellable, $this->context($order, $total, $context)), $configuration);
        $this->recalculate($order);

        return $added;
    }

    /**
     * @throws UnknownSellable when no catalogue sells it any more
     * @throws QuantityRefusal when the order would hold more units of the sellable than it may, or a resolver refuses the quantity
     */
    public function changeQuantity(Order $order, SellableReference $reference, int $quantity, PricingContext $context): void
    {
        $sellable = $this->sellable($reference, $order->currency);
        $this->checkQuantity($order, $sellable, $quantity - ($order->line($reference)->quantity ?? 0));

        $order->changeQuantity($reference, $quantity, $this->unitPrice($sellable, $this->context($order, $quantity, $context)));
        $order->resolve(CartIssueKind::QuantityAboveLimit, $reference);
        $this->recalculate($order);
    }

    public function remove(Order $order, SellableReference $reference): void
    {
        $order->remove($reference);
        $this->recalculate($order);
    }

    public function changeTaxZone(Order $order, ?string $zone): void
    {
        $order->changeTaxZone($zone);
        $this->recalculate($order);
    }

    /**
     * Bills the order to another address, then recomputes: a tax exemption given for the former one no longer lifts
     * any tax.
     */
    public function changeBillingAddress(Order $order, ?BillingAddress $address): void
    {
        $order->changeBillingAddress($address);
        $this->recalculate($order);
    }

    /**
     * Gives the cart the exemption the application verified on the buyer's proof, or takes it away, then recomputes.
     */
    public function exemptFromTax(Order $order, ?TaxExemption $exemption): void
    {
        $order->exemptFromTax($exemption);
        $this->recalculate($order);
    }

    /**
     * Sells at prices that include the taxes, or that do not, then recomputes: the same unit prices, the taxes taken
     * out of them or added to them.
     */
    public function changeTaxIncluded(Order $order, bool $included): void
    {
        $order->changeTaxIncluded($included);
        $this->recalculate($order);
    }

    /**
     * Sets the channel and the customer group the order is sold through and to, then prices every line again for
     * them and recomputes.
     */
    public function changeAudience(Order $order, ?string $channel, ?string $customerGroup, PricingContext $context): void
    {
        foreach ($order->lines() as $line) {
            $this->checkSoldThrough($line->reference, $channel);
        }

        $order->changeChannel($channel);
        $order->changeCustomerGroup($customerGroup);

        foreach ($order->lines() as $line) {
            $order->changeQuantity($line->reference, $line->quantity, $this->unitPrice($this->sellable($line->reference, $order->currency), $this->context($order, $line->quantity, $context)));
        }

        $this->recalculate($order);
    }

    /**
     * @throws MethodNotOffered when the order's channel does not offer the method
     */
    public function chooseDeliveryMethod(Order $order, ?string $method): void
    {
        if (null !== $method && !$this->offersDelivery($order, $method)) {
            throw MethodNotOffered::delivery($method, $order->channel());
        }

        $order->chooseDeliveryMethod($method);
        $this->recalculate($order);
    }

    public function enterCode(Order $order, string $code): void
    {
        $order->enterCode($code);
        $this->recalculate($order);
    }

    public function removeCode(Order $order, string $code): void
    {
        $order->removeCode($code);
        $this->recalculate($order);
    }

    /**
     * Offers the order as a gift, or no longer, with `null`, then recomputes, which charges the wrapping; options the
     * store does not offer are refused.
     */
    public function offerAsGift(Order $order, ?GiftOptions $options): void
    {
        if ($options instanceof GiftOptions) {
            $this->giftWrapping?->check($options);
        }

        $order->offerAsGift($options);
        $this->recalculate($order);
    }

    /**
     * Grants a discount by hand, then recomputes, which takes it off before the taxes.
     */
    public function grantManualDiscount(Order $order, ManualDiscount $discount): void
    {
        $order->grantManualDiscount($discount);
        $this->recalculate($order);
    }

    public function withdrawManualDiscount(Order $order, string $key): void
    {
        $order->withdrawManualDiscount($key);
        $this->recalculate($order);
    }

    /**
     * Reviews the cart one last time, then places it: what the buyer agrees to is what the resolvers and the processors
     * give now, not what they gave when the cart was last changed. With the order workflow, the cart is placed through
     * it, its guards and its events.
     *
     * @param string|null $actor who places it, for the journal
     *
     * @throws OrderLocked when the review leaves issues on the cart: the application commits the cart, so that they
     *                     stay, and shows them
     */
    public function place(Order $order, DateTimeImmutable $at, ?string $actor = null): void
    {
        $issues = $this->review($order, $at);

        if ([] !== $issues) {
            throw OrderLocked::issues($order->number, $issues);
        }

        if ($this->lifecycle instanceof OrderLifecycle) {
            $this->lifecycle->place($order, $at, $actor);

            return;
        }

        $order->place($at);
    }

    /**
     * Reviews the cart against what is sold now, for its channel and customer group, then recomputes it. A line no
     * longer sold — no resolver sells it, its channel does not, or the stock no longer covers it — keeps an issue until
     * it is removed or sold again. Lines that hold more units of a sellable than an order may keep an issue until the
     * buyer lowers them. A line whose unit price changed takes the new price and keeps an issue, with the
     * price the buyer saw, until the buyer acknowledges it. A payment method no longer accepted — by the store or by the
     * cart's channel — and a delivery method its channel no longer offers each keep an issue until another is chosen.
     *
     * @return list<CartIssue> the issues left on the cart
     */
    public function review(Order $order, DateTimeImmutable $at): array
    {
        $quantities = $this->quantities($order);

        foreach ($order->lines() as $line) {
            $units = $quantities[$line->reference->unconfigured()->value()];
            $sellable = $this->soldNow($line->reference, $order, $units);

            if (!$sellable instanceof Sellable) {
                $order->raise(CartIssue::unavailable($line->reference));

                continue;
            }

            $order->resolve(CartIssueKind::Unavailable, $line->reference);

            if (null !== $sellable->maxQuantity && $units > $sellable->maxQuantity) {
                $order->raise(CartIssue::quantityAboveLimit($line->reference));
            } else {
                $order->resolve(CartIssueKind::QuantityAboveLimit, $line->reference);
            }

            $price = $this->unitPrice($sellable, PricingContext::of($line->quantity, $at, $order->customerGroup(), $order->channel()));

            if (!$price->equals($line->unitPrice)) {
                $order->raise(CartIssue::priceChanged($line->reference, $line->unitPrice, $price));
                $order->changeQuantity($line->reference, $line->quantity, $price);
            }
        }

        $this->reviewMethods($order);

        $this->recalculate($order);

        return $order->issues();
    }

    private function reviewMethods(Order $order): void
    {
        $payment = $order->paymentMethod();

        if (null !== $payment && ($this->paymentMethods instanceof PaymentMethods || $this->channelMethods instanceof ChannelMethods)) {
            if (($this->paymentMethods?->accepts($payment) ?? true) && ($this->channelMethods?->acceptsPayment($order->channel(), $payment) ?? true)) {
                $order->resolve(CartIssueKind::PaymentMethodWithdrawn);
            } else {
                $order->raise(CartIssue::paymentMethodWithdrawn($payment));
            }
        }

        $delivery = $order->deliveryMethod();

        if (null === $delivery) {
            return;
        }

        if ($this->offersDelivery($order, $delivery)) {
            $order->resolve(CartIssueKind::DeliveryMethodWithdrawn);
        } else {
            $order->raise(CartIssue::deliveryMethodWithdrawn($delivery));
        }
    }

    private function offersDelivery(Order $order, string $method): bool
    {
        return $this->channelMethods?->offersDelivery($order->channel(), $method) ?? true;
    }

    /**
     * Runs every processor again, after a change the modifier did not make: a promotion code applied, a delivery
     * method chosen.
     */
    public function recalculate(Order $order): void
    {
        foreach ($this->processors as $processor) {
            $processor->process($order);
        }
    }

    /**
     * What the reference sells, asked without a line's configuration, with the options its catalogue declares.
     */
    private function sellable(SellableReference $reference, Currency $currency): Sellable
    {
        $reference = $reference->unconfigured();

        foreach ($this->sellables as $resolver) {
            if ($resolver->supports($reference->type)) {
                $sellable = $resolver->resolve($reference) ?? throw UnknownSellable::of($reference);

                return $sellable->withOptions($this->options->optionsOf($reference, $currency));
            }
        }

        throw UnknownSellable::of($reference);
    }

    /**
     * What the line sells, if it is still sold through the order's channel and its stock covers the units of every line
     * that sells it.
     */
    private function soldNow(SellableReference $reference, Order $order, int $quantity): ?Sellable
    {
        try {
            $sellable = $this->sellable($reference, $order->currency);
        } catch (UnknownSellable) {
            return null;
        }

        if (!new SellableOffers($this->availabilities)->of($reference, $order->channel())->orderable) {
            return null;
        }

        foreach ($this->stocks as $stock) {
            if (!$stock->covers($reference->unconfigured(), $quantity, $order)) {
                return null;
            }
        }

        return $sellable;
    }

    /**
     * The units of each sellable over the order's lines: two configured lines of one sellable share its stock.
     *
     * @return array<string, int> the unconfigured reference's value → units
     */
    private function quantities(Order $order): array
    {
        $quantities = [];

        foreach ($order->lines() as $line) {
            $key = $line->reference->unconfigured()->value();
            $quantities[$key] = ($quantities[$key] ?? 0) + $line->quantity;
        }

        return $quantities;
    }

    /**
     * Checks the units the order would hold of the sellable over all its lines, with those added to it.
     */
    private function checkQuantity(Order $order, Sellable $sellable, int $added): void
    {
        $units = ($this->quantities($order)[$sellable->reference->value()] ?? 0) + $added;

        if (null !== $sellable->maxQuantity && $units > $sellable->maxQuantity) {
            throw QuantityRefused::above($sellable->reference, $sellable->maxQuantity, $units);
        }
    }

    private function checkSoldThrough(SellableReference $reference, ?string $channel): void
    {
        if (!new SellableOffers($this->availabilities)->of($reference, $channel)->orderable) {
            throw NotSoldThere::of($reference->unconfigured(), $channel);
        }
    }

    /**
     * The context a line is priced in: its whole quantity, and the order's channel and customer group unless the caller
     * gives its own.
     */
    private function context(Order $order, int $quantity, PricingContext $context): PricingContext
    {
        return PricingContext::of($quantity, $context->at, $context->customerGroup ?? $order->customerGroup(), $context->channel ?? $order->channel());
    }

    private function unitPrice(Sellable $sellable, PricingContext $context): Money
    {
        foreach ($this->prices as $resolver) {
            $price = $resolver->priceFor($sellable, $context);

            if (null !== $price) {
                return $price;
            }
        }

        return $sellable->unitPrice;
    }
}
