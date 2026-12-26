<?php

declare(strict_types=1);

namespace Phil\WebauthnStepUp\Contract;

/**
 * What separates, in a store every session shares, the challenges and confirmations of one sign-in from those of
 * another of the same person: without it, someone who holds a second session would use the confirmation the person gave
 * in theirs.
 */
interface StoreScope
{
    /**
     * A text that stays the same for the whole sign-in and that no other sign-in has, such as a random secret kept in
     * the session or the stable identifier of an API sign-in. Asked at each use of the store, never kept by it.
     */
    public function current(): string;
}
