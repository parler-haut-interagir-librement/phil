<?php

declare(strict_types=1);

namespace Phil\CommerceSubscriptionBundle\Domain\Subscription;

/**
 * Why a subscription ended.
 */
enum SubscriptionEnding: string
{
    /** Its subscriber or the shop cancelled it, at once or at the end of the period paid; or a gift reached its term. */
    case Cancelled = 'cancelled';

    /** Its payment failed as many times as allowed, or failed once it was cancelled. */
    case PaymentFailed = 'payment_failed';

    /** Its first period was never paid. */
    case Abandoned = 'abandoned';
}
