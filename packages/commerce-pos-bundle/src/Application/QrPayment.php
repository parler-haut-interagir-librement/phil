<?php

declare(strict_types=1);

namespace Phil\CommercePosBundle\Application;

use Phil\CommerceBundle\Domain\Model\Payment;

/**
 * A payment shown at the register as a QR code: the core's payment, and the page of its processor the code opens on
 * the customer's phone.
 */
final readonly class QrPayment
{
    public function __construct(
        public Payment $payment,
        public string $url,
    ) {
    }
}
