<?php

declare(strict_types=1);

namespace Phil\CouponsBundle\Tests\Functional\App;

use Phil\CouponsBundle\Infrastructure\Http\PendingCoupon;
use Symfony\Component\HttpFoundation\Response;

/**
 * A checkout as small as the tests need: it shows the code a link brought, if any.
 */
final readonly class CheckoutController
{
    public function __construct(
        private PendingCoupon $pending,
    ) {
    }

    public function __invoke(): Response
    {
        return new Response($this->pending->get()->value ?? 'none');
    }
}
