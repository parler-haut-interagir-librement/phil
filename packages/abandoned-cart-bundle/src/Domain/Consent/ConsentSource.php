<?php

declare(strict_types=1);

namespace Phil\AbandonedCartBundle\Domain\Consent;

/**
 * Where a change of consent came from. Consent is only ever given by the customer's own act — a box they ticked at
 * checkout, a choice in their preferences —; it is withdrawn the same ways, by the unsubscribe link of a reminder, or by the erasure of the person.
 */
enum ConsentSource: string
{
    /** A box the customer ticked at checkout, never ticked for them in advance. */
    case Checkout = 'checkout';

    /** A choice the customer made in their account or preferences. */
    case Preferences = 'preferences';

    /** The unsubscribe link of a reminder: it withdraws consent, never gives it. */
    case Unsubscribe = 'unsubscribe';

    /** The application, at the customer's request made another way: a message, a call, a desk. */
    case Application = 'application';

    /** The erasure of the person's data: it withdraws consent, and the history survives as the proof of it. */
    case Erasure = 'erasure';
}
