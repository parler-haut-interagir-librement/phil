<?php

declare(strict_types=1);

namespace Phil\ConventionBundle\Infrastructure\Commerce;

use Phil\CommerceBundle\Domain\Event\OrderPurchased;
use Phil\CommerceBundle\Domain\Model\Order;
use Phil\CommerceBundle\Domain\Repository\OrderRepository;
use Phil\ConventionBundle\Application\Programme;
use Phil\ConventionBundle\Domain\Exception\ConventionException;
use Phil\ConventionBundle\Domain\Role;
use Phil\ConventionBundle\Domain\ValueObject\SignUp;

/**
 * Signs the buyer up once the order is paid in full: at each `OrderPurchased` of phil/commerce-bundle, every line of
 * type `convention_session` signs the order's customer — the person's reference — up to play, through the order.
 *
 * The seat is the customer's own, whatever the quantity. A sign-up the programme refuses — the session cancelled, the
 * customer already signed up or busy at that time — is left out of the answer: the order stays paid, and the
 * application compares the two to refund it. A guest order signs nobody up.
 */
final readonly class SessionPurchases
{
    public function __construct(
        private OrderRepository $orders,
        private Programme $programme,
    ) {
    }

    /**
     * @return list<SignUp> the sign-ups made, seated or waiting when two bought the last seat at once
     *
     * @phpstan-impure the answer follows the order and the programme, which change between two calls
     */
    public function __invoke(OrderPurchased $event): array
    {
        $order = $this->orders->find($event->orderNumber);
        $customer = $order?->customer();

        if (!$order instanceof Order || null === $customer) {
            return [];
        }

        $signUps = [];

        foreach ($order->lines() as $line) {
            if (SessionSellables::TYPE !== $line->reference->type) {
                continue;
            }

            try {
                $signUps[] = $this->programme->signUp($line->reference->id, $customer, Role::Player, order: $event->orderNumber);
            } catch (ConventionException) {
                continue;
            }
        }

        return $signUps;
    }
}
