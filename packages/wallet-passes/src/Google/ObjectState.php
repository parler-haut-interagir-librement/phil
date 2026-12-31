<?php

declare(strict_types=1);

namespace Phil\WalletPasses\Google;

/**
 * Whether a pass can be used, as Google Wallet shows it.
 */
enum ObjectState: string
{
    case Active = 'ACTIVE';
    case Expired = 'EXPIRED';

    /** Cancelled, or erased at the request of the person: Google has no way to delete an object. */
    case Inactive = 'INACTIVE';
}
