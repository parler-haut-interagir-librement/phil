<?php

declare(strict_types=1);

namespace Phil\CommerceStorefrontBundle\Infrastructure\Twig\Components;

use Closure;
use Phil\CommerceBundle\Domain\Exception\QuantityRefusal;
use Phil\CommerceBundle\Domain\ValueObject\OrderLine;
use Phil\CommerceStorefrontBundle\Application\ActiveCart;
use Phil\CommerceStorefrontBundle\Application\Carts;
use Phil\CommerceStorefrontBundle\Infrastructure\Http\CartCookie;
use Phil\CommerceStorefrontBundle\Infrastructure\Http\StorefrontGuard;
use Phil\Ddd\Exception\DomainError;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Contracts\Translation\TranslatorInterface;
use Symfony\UX\LiveComponent\Attribute\AsLiveComponent;
use Symfony\UX\LiveComponent\Attribute\LiveAction;
use Symfony\UX\LiveComponent\Attribute\LiveArg;
use Symfony\UX\LiveComponent\Attribute\LiveProp;
use Symfony\UX\LiveComponent\DefaultActionTrait;

/**
 * The lines of the browser's cart, `<twig:PhilStorefrontCart />`: a plain form posting to the cart's update route,
 * which the component takes over when JavaScript runs, so that a quantity changes without a reload. The cart is always
 * the one of the request's cookie, never a prop, and every change asks the CSRF check again.
 */
#[AsLiveComponent(name: 'PhilStorefrontCart', template: '@PhilCommerceStorefront/components/Cart.html.twig', exposePublicProps: false)]
final class CartComponent
{
    use DefaultActionTrait;

    /**
     * The quantities typed, by `lineKey()`: a position would name another line once the cart changed in another tab.
     *
     * @var array<string, int|string>
     */
    #[LiveProp(writable: true)]
    public array $quantities = [];

    /** What the live region says after a change, for this render. */
    public string $notice = '';

    public function __construct(
        private readonly Carts $carts,
        private readonly CartCookie $cookie,
        private readonly StorefrontGuard $guard,
        private readonly RequestStack $requests,
        private readonly TranslatorInterface $translator,
    ) {
    }

    public function mount(): void
    {
        $this->quantities = $this->currentQuantities();
    }

    public function getCart(): ?ActiveCart
    {
        $request = $this->requests->getCurrentRequest();

        return $request instanceof Request ? $this->carts->current($this->cookie->token($request)) : null;
    }

    public function getToken(): string
    {
        return $this->guard->token();
    }

    public function getMaxQuantity(): int
    {
        return $this->carts->maxQuantity();
    }

    /**
     * The key of a line in `quantities`: a hash, since a reference may hold a dot or a bracket, which mean something in
     * `data-model`, after a letter, since PHP turns a key of digits into an integer.
     */
    public function lineKey(OrderLine $line): string
    {
        return 'l'.substr(hash('sha256', $line->reference->value()), 0, 32);
    }

    /**
     * Applies the quantities typed, each line whose quantity changed; none of them when a line shown has left the cart.
     */
    #[LiveAction]
    public function save(#[LiveArg] string $token): void
    {
        $this->change($token, function (ActiveCart $active, ?string $cookie): bool {
            $lines = [];

            foreach ($active->order->lines() as $line) {
                $lines[$this->lineKey($line)] = $line;
            }

            if ([] !== array_diff_key($this->quantities, $lines)) {
                return false;
            }

            foreach ($lines as $key => $line) {
                $quantity = $this->quantities[$key] ?? null;
                $quantity = \is_int($quantity) || (\is_string($quantity) && 1 === preg_match('/^\d{1,4}$/D', $quantity)) ? (int) $quantity : null;

                if (null !== $quantity && $quantity !== $line->quantity) {
                    $this->carts->changeQuantity($cookie, $line->reference->value(), $quantity);
                }
            }

            return true;
        });
    }

    /**
     * @param string $line the value of the line's reference, as the cart page names it
     */
    #[LiveAction]
    public function remove(#[LiveArg] string $line, #[LiveArg] string $token): void
    {
        $this->change($token, function (ActiveCart $active, ?string $cookie) use ($line): bool {
            if (!array_any($active->order->lines(), static fn (OrderLine $held): bool => $held->reference->value() === $line)) {
                return false;
            }

            $this->carts->remove($cookie, $line);

            return true;
        });
    }

    /**
     * @param Closure(ActiveCart, string|null): bool $change whether the cart still held the lines the page showed
     */
    private function change(string $token, Closure $change): void
    {
        $request = $this->requests->getCurrentRequest();
        $cookie = $request instanceof Request ? $this->cookie->token($request) : null;
        $active = $this->carts->current($cookie);

        try {
            if (!$this->guard->isTrusted($token) || !$active instanceof ActiveCart) {
                $this->notice = $this->trans('storefront.refused.stale');

                return;
            }

            $this->notice = $this->trans($change($active, $cookie) ? 'storefront.cart.updated' : 'storefront.cart.changed');
        } catch (QuantityRefusal $quantityRefusal) {
            $this->notice = [] === $quantityRefusal->messages ? $this->trans('storefront.refused.update') : implode(' ', $quantityRefusal->messages);

            // The quantities typed stay in the form, for the buyer to correct the one refused.
            return;
        } catch (DomainError) {
            $this->notice = $this->trans('storefront.refused.update');
        }

        $this->quantities = $this->currentQuantities();
    }

    /**
     * @return array<string, int>
     */
    private function currentQuantities(): array
    {
        $quantities = [];

        foreach ($this->getCart()?->order->lines() ?? [] as $line) {
            $quantities[$this->lineKey($line)] = $line->quantity;
        }

        return $quantities;
    }

    private function trans(string $key): string
    {
        return $this->translator->trans($key, [], 'phil_commerce_storefront');
    }
}
