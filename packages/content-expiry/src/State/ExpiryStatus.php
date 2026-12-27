<?php

declare(strict_types=1);

namespace Phil\ContentExpiry\State;

/**
 * How a content stands, the most pressing first.
 */
enum ExpiryStatus: string
{
    /** Not to be read by the public before its date. */
    case Embargoed = 'embargoed';

    /** Past its expiry date, whether or not its action has been applied. */
    case Expired = 'expired';

    /** Its verification has lapsed, or never came in time. */
    case Unverified = 'unverified';

    /** Its verification lapses soon. */
    case ReviewDue = 'review_due';

    /** Old enough for readers to be told. */
    case Dated = 'dated';

    case Current = 'current';

    public function translationKey(): string
    {
        return 'status.'.$this->value;
    }
}
