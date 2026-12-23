<?php

declare(strict_types=1);

namespace Phil\CommercePaymentPlansBundle\Domain\Exception;

use RuntimeException;

/**
 * The plan was written by someone else since this copy was read, so the copy is not stored: roll back, read the plan
 * again and redo the change.
 */
final class PaymentPlanChanged extends RuntimeException
{
    public static function since(string $orderNumber): self
    {
        return new self(\sprintf('The plan of the order %s changed since it was read: read it again.', PaymentPlanRefused::excerpt($orderNumber)));
    }
}
