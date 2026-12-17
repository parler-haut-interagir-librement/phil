<?php

declare(strict_types=1);

namespace Phil\CommerceStorefrontBundle\Infrastructure\Http;

use Phil\CommerceBundle\Domain\Model\Order;
use Phil\CommerceBundle\Domain\ValueObject\PaymentStart;
use Phil\CommerceStorefrontBundle\Application\CheckoutFlow;
use Phil\CommerceStorefrontBundle\Application\PaymentRetries;
use Phil\DddBundle\Domain\Exception\DomainError;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * The page a payment link opens: the order's lines and totals, as placed, and the form that pays what it still lacks.
 * It shows neither the buyer's email nor their address, which the link's holder may not be. A link that opens nothing
 * answers the same page, whatever the reason; opening the page changes nothing, the form does, with the CSRF token.
 */
final readonly class PaymentRetryController
{
    public const string SHOW = 'phil_commerce_storefront_pay_again';

    public function __construct(
        private PaymentRetries $retries,
        private CheckoutFlow $flow,
        private StorefrontGuard $guard,
        private Pages $pages,
        private TranslatorInterface $translator,
    ) {
    }

    public function __invoke(Request $request): Response
    {
        // The token comes in the query string of the link, then in the form, as the claim links do.
        $token = mb_substr($request->isMethod('POST') ? $request->request->getString('token') : $request->query->getString('token'), 0, 200);
        $order = $this->retries->open($token);

        if (!$order instanceof Order) {
            return $this->withoutReferrer($this->pages->render('pay_again/closed.html.twig', [], Response::HTTP_NOT_FOUND));
        }

        $error = null;

        if ($request->isMethod('POST')) {
            if (!$this->guard->isTrustedRequest($request)) {
                return $this->pages->refused($this->translator->trans('storefront.refused.stale', [], 'phil_commerce_storefront'), CatalogueController::LIST);
            }

            try {
                $start = $this->retries->pay($token, $request->request->getString('payment_method'));
            } catch (DomainError) {
                $start = null;
                $error = $this->translator->trans('storefront.pay_again.failed', [], 'phil_commerce_storefront');
            }

            if (null !== $start?->redirectUrl) {
                return new RedirectResponse($start->redirectUrl, Response::HTTP_SEE_OTHER);
            }

            if ($start instanceof PaymentStart) {
                return $this->withoutReferrer($this->pages->render(null === $start->clientSecret ? 'pay_again/started.html.twig' : 'checkout/pay.html.twig', ['order' => $order, 'payment' => $start]));
            }
        }

        return $this->withoutReferrer($this->pages->render('pay_again/show.html.twig', [
            'order' => $order,
            'token' => $token,
            'payment_methods' => $this->flow->paymentMethods(),
            'error' => $error,
        ], null === $error ? Response::HTTP_OK : Response::HTTP_UNPROCESSABLE_ENTITY));
    }

    /**
     * A link out of the page does not carry the token to another site.
     */
    private function withoutReferrer(Response $response): Response
    {
        $response->headers->set('Referrer-Policy', 'no-referrer');

        return $response;
    }
}
