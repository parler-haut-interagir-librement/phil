<?php

declare(strict_types=1);

namespace Phil\TradeInBundle\Domain;

/**
 * When the seller's identity is checked and kept in the purchase register. Cash is never paid without it; some laws on
 * second-hand dealers ask for it on every purchase, credit included.
 */
enum IdentityPolicy: string
{
    case Cash = 'cash';
    case Always = 'always';

    public function requiresIdentityFor(PayoutMethod $payout): bool
    {
        return self::Always === $this || PayoutMethod::Cash === $payout;
    }
}
