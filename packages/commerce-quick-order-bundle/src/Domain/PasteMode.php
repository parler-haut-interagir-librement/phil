<?php

declare(strict_types=1);

namespace Phil\CommerceQuickOrderBundle\Domain;

/**
 * What a quantity pasted, loaded or reordered does to the line already in the cart.
 */
enum PasteMode: string
{
    /** The cart holds the quantity asked for, whatever it held before: pasting the same list twice changes nothing. */
    case SetTo = 'set_to';

    /** The quantity asked for is added to what the cart already holds. */
    case Add = 'add';

    /**
     * What the cart holds once the quantity asked for is applied to what it holds now.
     */
    public function resulting(int $inCart, int $asked): int
    {
        return self::SetTo === $this ? $asked : $inCart + $asked;
    }
}
