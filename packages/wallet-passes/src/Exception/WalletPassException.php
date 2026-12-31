<?php

declare(strict_types=1);

namespace Phil\WalletPasses\Exception;

use Throwable;

/**
 * Every exception phil/wallet-passes throws: one catch takes them all. No message holds a key, a token, a password or
 * the message of a barcode.
 */
interface WalletPassException extends Throwable
{
}
