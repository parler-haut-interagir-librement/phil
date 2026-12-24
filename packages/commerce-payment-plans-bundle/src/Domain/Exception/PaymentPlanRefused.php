<?php

declare(strict_types=1);

namespace Phil\CommercePaymentPlansBundle\Domain\Exception;

use DomainException;
use Phil\Ddd\Exception\DomainError;

/**
 * Terms, or a payment plan, that cannot be made or changed as asked.
 */
final class PaymentPlanRefused extends DomainException implements DomainError
{
    public static function because(string $reason): self
    {
        return new self($reason);
    }

    public static function alreadyOpen(string $orderNumber): self
    {
        return new self(\sprintf('The order %s is already paid in instalments.', $orderNumber));
    }

    public static function scheduleChanged(string $orderNumber): self
    {
        return new self(\sprintf('The schedule of the order %s is no longer the one accepted: show the new one.', $orderNumber));
    }

    /**
     * The start of a value a refusal quotes: enough to recognise it, never a whole payload in a log.
     */
    public static function excerpt(string $value): string
    {
        return mb_substr($value, 0, 80);
    }
}
