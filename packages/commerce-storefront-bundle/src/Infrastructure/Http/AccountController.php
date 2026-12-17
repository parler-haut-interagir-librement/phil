<?php

declare(strict_types=1);

namespace Phil\CommerceStorefrontBundle\Infrastructure\Http;

use Phil\CommerceBundle\Domain\Model\Order;
use Phil\CommerceStorefrontBundle\Application\CustomerOrderList;
use Phil\CommerceStorefrontBundle\Application\PaymentRetries;
use Phil\CommerceStorefrontBundle\Infrastructure\Security\OrderVoter;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * The orders of the signed-in customer, the page of one of them, and its payment again while it owes something. A
 * visitor who is no customer is sent to sign in by Symfony Security; an order of another customer is refused by
 * `OrderVoter`.
 */
final readonly class AccountController
{
    public const string ORDERS = 'phil_commerce_storefront_account_orders';

    public const string ORDER = 'phil_commerce_storefront_account_order';

    public const string PAY_AGAIN = 'phil_commerce_storefront_account_order_pay_again';

    public function __construct(
        private CustomerOrderList $orders,
        private StorefrontContext $context,
        private Pages $pages,
        private StorefrontGuard $guard,
        private TranslatorInterface $translator,
        private ?AuthorizationCheckerInterface $authorization = null,
        private ?PaymentRetries $retries = null,
    ) {
    }

    public function orders(Request $request): Response
    {
        $customer = $this->context->customer() ?? throw new AccessDeniedException('Only a customer has orders.');
        $after = $request->query->getString('after');
        [$orders, $next] = $this->orders->page($customer, 1 === preg_match('/^[\x21-\x7E]{1,64}$/D', $after) ? $after : null);

        return $this->pages->render('account/orders.html.twig', [
            'orders' => $orders,
            'next_url' => null === $next ? null : $this->pages->url(self::ORDERS, ['after' => $next]),
        ]);
    }

    public function order(string $number): Response
    {
        $order = $this->customerOrder($number);

        return $this->pages->render('account/order.html.twig', [
            'order' => $order,
            'checkout' => $this->orders->checkoutOf($order),
            'pays_again' => $this->retries?->owes($order) ?? false,
        ]);
    }

    /**
     * Opens the page that pays the order again through a new payment link, as the confirmation does for a guest.
     */
    public function payAgain(Request $request, string $number): Response
    {
        if (!$this->guard->isTrustedRequest($request)) {
            return $this->pages->refused($this->translator->trans('storefront.refused.stale', [], 'phil_commerce_storefront'), self::ORDERS);
        }

        $order = $this->customerOrder($number);

        if (!$this->retries instanceof PaymentRetries || !$this->retries->owes($order)) {
            return $this->pages->redirect(self::ORDER, ['number' => $number]);
        }

        return $this->pages->redirect(PaymentRetryController::SHOW, ['token' => $this->retries->link($order)]);
    }

    private function customerOrder(string $number): Order
    {
        $this->context->customer() ?? throw new AccessDeniedException('Only a customer has orders.');
        $order = $this->orders->find($number);

        if (!$order instanceof Order || !$this->authorization instanceof AuthorizationCheckerInterface) {
            throw new NotFoundHttpException('No such order.');
        }

        if (!$this->authorization->isGranted(OrderVoter::VIEW, $order)) {
            throw new AccessDeniedException("The order is another customer's.");
        }

        return $order;
    }
}
