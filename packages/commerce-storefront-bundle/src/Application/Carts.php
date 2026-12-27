<?php

declare(strict_types=1);

namespace Phil\CommerceStorefrontBundle\Application;

use Phil\CommerceBundle\Application\Channels;
use Phil\CommerceBundle\Application\OrderModifier;
use Phil\CommerceBundle\Application\SecretToken;
use Phil\CommerceBundle\Domain\Model\Order;
use Phil\CommerceBundle\Domain\Order\OrderState;
use Phil\CommerceBundle\Domain\Repository\OrderRepository;
use Phil\CommerceBundle\Domain\ValueObject\PricingContext;
use Phil\CommerceBundle\Domain\ValueObject\SellableReference;
use Phil\CommerceCatalogBundle\Application\ProductAccess;
use Phil\CommerceCatalogBundle\Application\ProductSellables;
use Phil\CommerceCatalogBundle\Domain\Model\Product;
use Phil\CommerceCatalogBundle\Domain\Repository\ProductRepository;
use Phil\CommerceCatalogBundle\Domain\ValueObject\Shopper;
use Phil\CommerceStorefrontBundle\Application\Contract\OrderNumbers;
use Phil\CommerceStorefrontBundle\Application\Contract\UnitOfWork;
use Phil\CommerceStorefrontBundle\Domain\Exception\StorefrontRefused;
use Phil\CommerceStorefrontBundle\Domain\Model\Cart;
use Phil\CommerceStorefrontBundle\Domain\Repository\CartRepository;
use Psr\Clock\ClockInterface;
use SensitiveParameter;

/**
 * The carts of browsers: an order in the cart state, found by a random token that only its cookie holds — the store
 * keeps its SHA-256 —, opened at the first product added, and changed through the core's `OrderModifier`, which
 * prices each line on the server.
 *
 * - **A token that names nothing is no cart**: a malformed one is not even looked up.
 * - **Only a cart changes**: once its order is placed, the token still finds it for the confirmation page, and the
 *   next product added opens a new cart.
 * - **Quantities are bounded**, 1 to `$maxQuantity` per line.
 */
final readonly class Carts
{
    public function __construct(
        private CartRepository $carts,
        private OrderRepository $orders,
        private Channels $channels,
        private OrderModifier $modifier,
        private OrderNumbers $numbers,
        private ProductRepository $products,
        private ProductAccess $access,
        private UnitOfWork $work,
        private ClockInterface $clock,
        private int $maxQuantity = 99,
    ) {
    }

    /**
     * The cart the token names, whatever the state of its order: what the confirmation page reads.
     */
    public function find(#[SensitiveParameter] ?string $token): ?ActiveCart
    {
        $hash = null === $token ? null : SecretToken::hash($token);
        $cart = null === $hash ? null : $this->carts->find($hash);
        $order = $cart instanceof Cart ? $this->orders->find($cart->orderNumber) : null;

        return $cart instanceof Cart && $order instanceof Order ? new ActiveCart($cart, $order) : null;
    }

    /**
     * The cart the token names while its order is still a cart.
     */
    public function current(#[SensitiveParameter] ?string $token): ?ActiveCart
    {
        $active = $this->find($token);

        return $active instanceof ActiveCart && OrderState::Cart === $active->order->state() ? $active : null;
    }

    /**
     * Adds a product to the browser's cart, opening one when the token names none.
     *
     * @param Shopper|null $shopper who adds it; a guest of no group when null
     *
     * @return string|null the token of a cart opened now, for the cookie; `null` when the browser's cart was used
     *
     * @throws StorefrontRefused when the quantity is out of bounds, or the product reserved to others
     */
    public function add(#[SensitiveParameter] ?string $token, string $channel, string $sku, int $quantity, ?Shopper $shopper = null): ?string
    {
        $this->checkQuantity($quantity);
        $active = $this->current($token);
        $issued = null;
        $now = $this->clock->now();

        if (!$active instanceof ActiveCart) {
            [$issued, $hash] = SecretToken::create();
            $order = $this->channels->newOrder($this->channels->open($channel), $this->numbers->next($channel));
            $active = new ActiveCart(Cart::open($hash, $order->number, $channel, $now), $order);
        }

        $reference = SellableReference::of(ProductSellables::TYPE, $sku);
        $this->checkQuantity($quantity + ($active->order->line($reference)->quantity ?? 0));
        $product = $this->products->find($sku);

        if ($product instanceof Product && !$this->access->admits($product, $shopper ?? Shopper::guest())) {
            throw StorefrontRefused::because('The store has no such product.');
        }

        $this->modifier->add($active->order, $reference, $quantity, $this->context($active->order, $quantity));

        if (null !== $issued) {
            $this->orders->add($active->order);
            $this->carts->add($active->cart);
        }

        $active->cart->touch($now);
        $this->work->commit();

        return $issued;
    }

    /**
     * Sets a line's quantity; 0 takes the line out.
     *
     * @param string $line the value of the line's reference, as the cart page names it
     *
     * @throws StorefrontRefused when there is no cart, no such line, or the quantity is out of bounds
     */
    public function changeQuantity(#[SensitiveParameter] ?string $token, string $line, int $quantity): void
    {
        if (0 === $quantity) {
            $this->remove($token, $line);

            return;
        }

        $this->checkQuantity($quantity);
        [$active, $reference] = $this->line($token, $line);
        $this->modifier->changeQuantity($active->order, $reference, $quantity, $this->context($active->order, $quantity));
        $active->cart->touch($this->clock->now());
        $this->work->commit();
    }

    /**
     * @throws StorefrontRefused when there is no cart or no such line
     */
    public function remove(#[SensitiveParameter] ?string $token, string $line): void
    {
        [$active, $reference] = $this->line($token, $line);
        $this->modifier->remove($active->order, $reference);
        $active->cart->touch($this->clock->now());
        $this->work->commit();
    }

    public function maxQuantity(): int
    {
        return $this->maxQuantity;
    }

    /**
     * @return array{ActiveCart, SellableReference}
     */
    private function line(?string $token, string $line): array
    {
        $active = $this->current($token) ?? throw StorefrontRefused::because('There is no cart to change.');

        foreach ($active->order->lines() as $orderLine) {
            if ($orderLine->reference->value() === $line) {
                return [$active, $orderLine->reference];
            }
        }

        throw StorefrontRefused::because('The cart has no such line.');
    }

    private function context(Order $order, int $quantity): PricingContext
    {
        return PricingContext::of($quantity, $this->clock->now(), $order->customerGroup(), $order->channel());
    }

    private function checkQuantity(int $quantity): void
    {
        if ($quantity < 1 || $quantity > $this->maxQuantity) {
            throw StorefrontRefused::because(\sprintf('A line holds 1 to %d units.', $this->maxQuantity));
        }
    }
}
