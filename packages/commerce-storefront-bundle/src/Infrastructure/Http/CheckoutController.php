<?php

declare(strict_types=1);

namespace Phil\CommerceStorefrontBundle\Infrastructure\Http;

use Phil\CommerceBundle\Domain\Model\Order;
use Phil\CommerceBundle\Domain\Order\CartIssueKind;
use Phil\CommerceBundle\Domain\Order\OrderState;
use Phil\CommerceBundle\Domain\ValueObject\CartIssue;
use Phil\CommerceBundle\Domain\ValueObject\SellableReference;
use Phil\CommerceStorefrontBundle\Application\ActiveCart;
use Phil\CommerceStorefrontBundle\Application\Carts;
use Phil\CommerceStorefrontBundle\Application\CheckoutFlow;
use Phil\CommerceStorefrontBundle\Application\Contract\ClaimLinkRequests;
use Phil\CommerceStorefrontBundle\Application\Contract\CustomerAccounts;
use Phil\CommerceStorefrontBundle\Application\GuestClaims;
use Phil\CommerceStorefrontBundle\Application\PaymentRetries;
use Phil\CommerceStorefrontBundle\Domain\Exception\ReviewOutdated;
use Phil\CommerceStorefrontBundle\Domain\Model\Checkout;
use Phil\CommerceStorefrontBundle\Domain\ValueObject\EmailAddress;
use Phil\CommerceStorefrontBundle\Domain\ValueObject\ShippingAddress;
use Phil\Ddd\Exception\DomainError;
use Phil\Money\Money;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Checkout in plain forms: the buyer's details, the delivery when the store offers a choice, the review that places
 * the order and starts its payment, and the confirmation. Every page is private; every form carries the CSRF token,
 * and the review an idempotency key, so that a second submission of it places nothing, and the fingerprint of what it
 * shows, so that an order changed since is shown again instead of being placed. The review shows the issues the core keeps on the cart; the confirmation of an order that still owes offers to pay it again.
 */
final readonly class CheckoutController
{
    public const string DETAILS = 'phil_commerce_storefront_checkout';

    public const string DELIVERY = 'phil_commerce_storefront_checkout_delivery';

    public const string REVIEW = 'phil_commerce_storefront_checkout_review';

    public const string PLACE = 'phil_commerce_storefront_checkout_place';

    public const string COMPLETE = 'phil_commerce_storefront_checkout_complete';

    public const string SEND_CLAIM = 'phil_commerce_storefront_checkout_claim';

    public const string ACKNOWLEDGE = 'phil_commerce_storefront_checkout_acknowledge';

    public const string PAY_AGAIN = 'phil_commerce_storefront_checkout_pay_again';

    public function __construct(
        private Carts $carts,
        private CheckoutFlow $flow,
        private CustomerAccounts $accounts,
        private CartCookie $cookie,
        private StorefrontGuard $guard,
        private StorefrontContext $context,
        private Pages $pages,
        private TranslatorInterface $translator,
        private ?GuestClaims $claims = null,
        private ?ClaimLinkRequests $claimRequests = null,
        private ?PaymentRetries $retries = null,
    ) {
    }

    public function details(Request $request): Response
    {
        $active = $this->carts->current($this->cookie->token($request));

        if (!$active instanceof ActiveCart || $active->order->isEmpty()) {
            return $this->pages->redirect(CartController::SHOW);
        }

        $error = null;
        $values = $this->values($this->flow->checkoutOf($active));

        if ($request->isMethod('POST')) {
            if (!$this->guard->isTrustedRequest($request)) {
                return $this->pages->refused($this->trans('storefront.refused.stale'), self::DETAILS);
            }

            $values = $this->posted($request);

            try {
                $this->flow->describe(
                    $active,
                    EmailAddress::of($values['email']),
                    ShippingAddress::of($values['name'], $values['line1'], $values['line2'], $values['locality'], $values['region'], $values['postal_code'], $values['country']),
                    '1' === $request->request->getString('create_account'),
                );

                return $this->pages->redirect([] === $this->flow->deliveryOptions($active) ? self::REVIEW : self::DELIVERY);
            } catch (DomainError) {
                $error = $this->trans('storefront.checkout.invalid_details');
            }
        }

        return $this->pages->render('checkout/details.html.twig', [
            'cart' => $active,
            'values' => $values,
            'error' => $error,
            'offers_account' => null === $this->context->customer() && $this->accounts->registers(),
        ], null === $error ? Response::HTTP_OK : Response::HTTP_UNPROCESSABLE_ENTITY);
    }

    public function delivery(Request $request): Response
    {
        $active = $this->describedCart($request);

        if (!$active instanceof ActiveCart) {
            return $this->pages->redirect(self::DETAILS);
        }

        $options = $this->flow->deliveryOptions($active);
        $withdrawn = null !== $active->order->deliveryMethod() && $this->flow->needsDelivery($active);

        if ([] === $options && !$withdrawn) {
            return $this->pages->redirect(self::REVIEW);
        }

        $error = null;

        if ($request->isMethod('POST')) {
            if (!$this->guard->isTrustedRequest($request)) {
                return $this->pages->refused($this->trans('storefront.refused.stale'), self::DELIVERY);
            }

            try {
                $this->flow->chooseDelivery($active, $request->request->getString('method'));

                return $this->pages->redirect(self::REVIEW);
            } catch (DomainError) {
                $error = $this->trans('storefront.checkout.invalid_delivery');
            }
        }

        return $this->pages->render('checkout/delivery.html.twig', [
            'cart' => $active,
            'options' => $options,
            'chosen' => $active->order->deliveryMethod(),
            'withdrawn' => $withdrawn,
            'error' => $error,
        ], null === $error ? Response::HTTP_OK : Response::HTTP_UNPROCESSABLE_ENTITY);
    }

    public function review(Request $request): Response
    {
        $active = $this->describedCart($request);

        if (!$active instanceof ActiveCart) {
            return $this->pages->redirect(self::DETAILS);
        }

        if ($this->flow->needsDelivery($active)) {
            return $this->pages->redirect(self::DELIVERY);
        }

        return $this->pages->render('checkout/review.html.twig', [
            'cart' => $active,
            'checkout' => $this->flow->checkoutOf($active),
            'issues' => $this->issues($active->order),
            'changed' => '1' === $request->query->getString('changed'),
            'reviewed' => $this->flow->fingerprint($active),
            'payment_methods' => $this->flow->paymentMethods(),
            'idempotency_key' => sodium_bin2base64(random_bytes(24), \SODIUM_BASE64_VARIANT_URLSAFE_NO_PADDING),
        ]);
    }

    public function place(Request $request): Response
    {
        if (!$this->guard->isTrustedRequest($request)) {
            return $this->pages->refused($this->trans('storefront.refused.stale'), self::REVIEW);
        }

        $active = $this->carts->find($this->cookie->token($request));

        if (!$active instanceof ActiveCart) {
            return $this->pages->redirect(CartController::SHOW);
        }

        try {
            $placement = $this->flow->place(
                $active,
                $request->request->getString('idempotency_key'),
                $request->request->getString('payment_method'),
                $request->request->getString('reviewed'),
                $this->context->customer(),
            );
        } catch (ReviewOutdated) {
            return $this->pages->redirect(self::REVIEW, ['changed' => '1']);
        } catch (DomainError) {
            if ($this->flow->needsDelivery($active)) {
                return $this->pages->redirect(self::DELIVERY);
            }

            if ([] !== $active->order->issues()) {
                return $this->pages->redirect(self::REVIEW);
            }

            return $this->pages->refused($this->trans('storefront.checkout.not_placed'), self::REVIEW, Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        $redirect = $placement->payment?->redirectUrl;

        if (null !== $redirect) {
            return new RedirectResponse($redirect, Response::HTTP_SEE_OTHER);
        }

        if (null !== $placement->payment?->clientSecret) {
            return $this->pages->render('checkout/pay.html.twig', ['order' => $active->order, 'payment' => $placement->payment]);
        }

        return $this->pages->redirect(self::COMPLETE);
    }

    public function complete(Request $request): Response
    {
        $active = $this->carts->find($this->cookie->token($request));

        if (!$active instanceof ActiveCart || OrderState::Cart === $active->order->state()) {
            return $this->pages->redirect(CartController::SHOW);
        }

        $checkout = $this->flow->checkoutOf($active);

        return $this->pages->render('checkout/complete.html.twig', [
            'order' => $active->order,
            'checkout' => $checkout,
            'offers_claim' => $this->claims instanceof GuestClaims && null === $active->order->customer() && null === $checkout?->claimedBy() && $checkout?->email() instanceof EmailAddress,
            'claim_sent' => '1' === $request->query->getString('sent'),
            'pays_again' => $this->retries?->owes($active->order) ?? false,
        ]);
    }

    public function acknowledge(Request $request): Response
    {
        if (!$this->guard->isTrustedRequest($request)) {
            return $this->pages->refused($this->trans('storefront.refused.stale'), self::REVIEW);
        }

        $active = $this->carts->current($this->cookie->token($request));

        if (!$active instanceof ActiveCart || $active->order->isEmpty()) {
            return $this->pages->redirect(CartController::SHOW);
        }

        $this->flow->acknowledgePriceChanges($active);

        return $this->pages->redirect(self::REVIEW);
    }

    /**
     * Opens the page that pays the order of this browser's cart again, through a new payment link.
     */
    public function payAgain(Request $request): Response
    {
        if (!$this->guard->isTrustedRequest($request)) {
            return $this->pages->refused($this->trans('storefront.refused.stale'), self::COMPLETE);
        }

        $active = $this->carts->find($this->cookie->token($request));

        if (!$active instanceof ActiveCart || !$this->retries instanceof PaymentRetries || !$this->retries->owes($active->order)) {
            return $this->pages->redirect(self::COMPLETE);
        }

        return $this->pages->redirect(PaymentRetryController::SHOW, ['token' => $this->retries->link($active->order)]);
    }

    public function sendClaim(Request $request): Response
    {
        if (!$this->guard->isTrustedRequest($request)) {
            return $this->pages->refused($this->trans('storefront.refused.stale'), self::COMPLETE);
        }

        $active = $this->carts->find($this->cookie->token($request));

        if ($active instanceof ActiveCart && $this->claims instanceof GuestClaims) {
            $this->claimRequests?->request($active->order->number, $request->getLocale());
        }

        // The same answer whether a link went or not, so that the page tells nothing about the order's address.
        return $this->pages->redirect(self::COMPLETE, ['sent' => '1']);
    }

    /**
     * @return list<array{kind: string, description: string, seen: ?Money, new: ?Money, method: ?string}>
     */
    private function issues(Order $order): array
    {
        $descriptions = [];

        foreach ($order->lines() as $line) {
            $descriptions[$line->reference->value()] = $line->description;
        }

        return array_map(static fn (CartIssue $issue): array => [
            'kind' => $issue->kind->value,
            'description' => $issue->line instanceof SellableReference ? $descriptions[$issue->line->value()] ?? $issue->line->value() : (''),
            'seen' => $issue->seenPrice,
            'new' => $issue->newPrice,
            'method' => CartIssueKind::PaymentMethodWithdrawn === $issue->kind ? $issue->paymentMethod : null,
        ], $order->issues());
    }

    private function describedCart(Request $request): ?ActiveCart
    {
        $active = $this->carts->current($this->cookie->token($request));
        $checkout = $active instanceof ActiveCart ? $this->flow->checkoutOf($active) : null;

        return $checkout instanceof Checkout && $checkout->isDescribed() && !$active->order->isEmpty() ? $active : null;
    }

    /**
     * @return array{email: string, name: string, line1: string, line2: string, locality: string, region: string, postal_code: string, country: string}
     */
    private function values(?Checkout $checkout): array
    {
        $address = $checkout?->address();

        return [
            'email' => $checkout?->email()->value ?? '',
            'name' => $address->name ?? '',
            'line1' => $address->line1 ?? '',
            'line2' => $address->line2 ?? '',
            'locality' => $address->locality ?? '',
            'region' => $address->region ?? '',
            'postal_code' => $address->postalCode ?? '',
            'country' => $address->country ?? '',
        ];
    }

    /**
     * @return array{email: string, name: string, line1: string, line2: string, locality: string, region: string, postal_code: string, country: string}
     */
    private function posted(Request $request): array
    {
        $field = static fn (string $name): string => mb_substr($request->request->getString($name), 0, 300);

        return [
            'email' => $field('email'),
            'name' => $field('name'),
            'line1' => $field('line1'),
            'line2' => $field('line2'),
            'locality' => $field('locality'),
            'region' => $field('region'),
            'postal_code' => $field('postal_code'),
            'country' => $field('country'),
        ];
    }

    private function trans(string $key): string
    {
        return $this->translator->trans($key, [], 'phil_commerce_storefront');
    }
}
