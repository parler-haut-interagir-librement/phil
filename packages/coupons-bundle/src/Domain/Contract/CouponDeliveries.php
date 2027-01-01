<?php

declare(strict_types=1);

namespace Phil\CouponsBundle\Domain\Contract;

use Phil\CouponsBundle\Domain\Code;

/**
 * Which codes were sent to the person they were drawn for: a code is drawn before it is sent, so that having one does
 * not say that its notice left.
 */
interface CouponDeliveries
{
    public function wasSent(Code $code): bool;

    /**
     * Records that the code was sent now; sent again, it keeps the last moment.
     */
    public function recordSent(Code $code): void;
}
