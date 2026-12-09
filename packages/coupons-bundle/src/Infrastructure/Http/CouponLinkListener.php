<?php

declare(strict_types=1);

namespace Phil\CouponsBundle\Infrastructure\Http;

use Phil\CouponsBundle\Domain\Code;
use Symfony\Component\HttpKernel\Event\RequestEvent;

/**
 * Opens the shop with the code applied: a link such as `/donate?coupon=SPRING-2026` keeps the code in the session,
 * where `PendingCoupon` finds it at checkout. A text that cannot be a code is ignored; whether the code exists and
 * applies is checked at the purchase, never by the link.
 */
final readonly class CouponLinkListener
{
    public function __construct(
        private PendingCoupon $pending,
        private string $parameter,
    ) {
    }

    public function __invoke(RequestEvent $event): void
    {
        $request = $event->getRequest();
        $value = $request->query->all()[$this->parameter] ?? null;

        if (!$event->isMainRequest() || !\is_string($value) || !$request->hasSession()) {
            return;
        }

        $code = Code::tryFrom($value);

        if ($code instanceof Code) {
            $this->pending->keep($code);
        }
    }
}
