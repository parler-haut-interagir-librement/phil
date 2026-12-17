<?php

declare(strict_types=1);

namespace Phil\CommerceStorefrontBundle\Infrastructure\Twig\Components;

use Closure;
use Phil\CommerceBundle\Domain\ValueObject\OrderLine;
use Phil\CommerceStorefrontBundle\Application\ActiveCart;
use Phil\CommerceStorefrontBundle\Application\Carts;
use Phil\CommerceStorefrontBundle\Infrastructure\Http\CartCookie;
use Phil\CommerceStorefrontBundle\Infrastructure\Http\StorefrontGuard;
use Phil\DddBundle\Domain\Exception\DomainError;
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
     * The quantities typed, by the line's position in the cart.
     *
     * @var array<int, int|string>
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
     * Applies the quantities typed, each line whose quantity changed.
     */
    #[LiveAction]
    public function save(#[LiveArg] string $token): void
    {
        $this->change($token, function (ActiveCart $active, ?string $cookie): void {
            foreach ($active->order->lines() as $index => $line) {
                $quantity = $this->quantities[$index] ?? null;
                $quantity = \is_int($quantity) || (\is_string($quantity) && 1 === preg_match('/^\d{1,4}$/D', $quantity)) ? (int) $quantity : null;

                if (null !== $quantity && $quantity !== $line->quantity) {
                    $this->carts->changeQuantity($cookie, $line->reference->value(), $quantity);
                }
            }
        });
    }

    #[LiveAction]
    public function remove(#[LiveArg] int $index, #[LiveArg] string $token): void
    {
        $this->change($token, function (ActiveCart $active, ?string $cookie) use ($index): void {
            $line = $active->order->lines()[$index] ?? null;

            if (null !== $line) {
                $this->carts->remove($cookie, $line->reference->value());
            }
        });
    }

    /**
     * @param Closure(ActiveCart, string|null): void $change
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

            $change($active, $cookie);
            $this->notice = $this->trans('storefront.cart.updated');
        } catch (DomainError) {
            $this->notice = $this->trans('storefront.refused.update');
        }

        $this->quantities = $this->currentQuantities();
    }

    /**
     * @return array<int, int>
     */
    private function currentQuantities(): array
    {
        $active = $this->getCart();

        return $active instanceof ActiveCart ? array_map(static fn (OrderLine $line): int => $line->quantity, $active->order->lines()) : [];
    }

    private function trans(string $key): string
    {
        return $this->translator->trans($key, [], 'phil_commerce_storefront');
    }
}
