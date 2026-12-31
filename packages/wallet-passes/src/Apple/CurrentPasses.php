<?php

declare(strict_types=1);

namespace Phil\WalletPasses\Apple;

/**
 * What builds the current version of a pass, for a phone that asks for it: the application implements it.
 */
interface CurrentPasses
{
    /**
     * The pass, its `UpdateAddress` with the same token as before; null when it no longer exists. A cancelled ticket
     * still exists: give it with `voided`.
     */
    public function current(string $passType, string $serial): ?CurrentPass;
}
