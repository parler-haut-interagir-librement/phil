<?php

declare(strict_types=1);

namespace Phil\CommerceStorefrontBundle\Infrastructure\Http;

use Phil\CommerceBundle\Domain\Exception\QuantityRefusal;
use Phil\CommerceStorefrontBundle\Application\Carts;
use Phil\Ddd\Exception\DomainError;
use Psr\Clock\ClockInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * The cart page and its plain forms: add a product, change the quantities, take a line out. Each form posts with the
 * CSRF token and comes back to the cart with a 303; the Live Component of the cart page does the same without a
 * reload.
 */
final readonly class CartController
{
    public const string SHOW = 'phil_commerce_storefront_cart';

    public const string ADD = 'phil_commerce_storefront_cart_add';

    public const string UPDATE = 'phil_commerce_storefront_cart_update';

    public function __construct(
        private Carts $carts,
        private CartCookie $cookie,
        private StorefrontGuard $guard,
        private StorefrontContext $context,
        private Pages $pages,
        private TranslatorInterface $translator,
        private ClockInterface $clock,
    ) {
    }

    public function show(Request $request): Response
    {
        return $this->pages->render('cart/show.html.twig', ['cart' => $this->carts->current($this->cookie->token($request))]);
    }

    public function add(Request $request): Response
    {
        if (!$this->guard->isTrustedRequest($request)) {
            return $this->pages->refused($this->trans('storefront.refused.stale'), self::SHOW);
        }

        try {
            $issued = $this->carts->add(
                $this->cookie->token($request),
                $this->context->channel($request),
                $request->request->getString('sku'),
                $request->request->getInt('quantity', 1),
                $this->context->shopper(),
            );
        } catch (QuantityRefusal $quantityRefusal) {
            return $this->quantityRefused($quantityRefusal, 'storefront.refused.add');
        } catch (DomainError) {
            return $this->pages->refused($this->trans('storefront.refused.add'), self::SHOW, Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        $response = $this->pages->redirect(self::SHOW);

        if (null !== $issued) {
            $this->cookie->attach($response, $issued, $this->clock->now());
        }

        return $response;
    }

    public function update(Request $request): Response
    {
        if (!$this->guard->isTrustedRequest($request)) {
            return $this->pages->refused($this->trans('storefront.refused.stale'), self::SHOW);
        }

        $token = $this->cookie->token($request);

        try {
            $remove = $request->request->getString('remove');

            if ('' !== $remove) {
                $this->carts->remove($token, $remove);
            } else {
                $lines = $request->request->all('lines');
                $quantities = $request->request->all('quantities');

                foreach (\array_slice($lines, 0, 200, true) as $index => $line) {
                    $quantity = $quantities[$index] ?? null;

                    if (\is_string($line) && \is_string($quantity) && 1 === preg_match('/^\d{1,4}$/D', $quantity)) {
                        $this->carts->changeQuantity($token, $line, (int) $quantity);
                    }
                }
            }
        } catch (QuantityRefusal $quantityRefusal) {
            return $this->quantityRefused($quantityRefusal, 'storefront.refused.update');
        } catch (DomainError) {
            return $this->pages->refused($this->trans('storefront.refused.update'), self::SHOW, Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        return $this->pages->redirect(self::SHOW);
    }

    /**
     * The rule's own words, which name the quantity allowed; `$otherwise` when it gives none.
     */
    private function quantityRefused(QuantityRefusal $refusal, string $otherwise): Response
    {
        return $this->pages->refused([] === $refusal->messages ? $this->trans($otherwise) : implode(' ', $refusal->messages), self::SHOW, Response::HTTP_UNPROCESSABLE_ENTITY);
    }

    private function trans(string $key): string
    {
        return $this->translator->trans($key, [], 'phil_commerce_storefront');
    }
}
