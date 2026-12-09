<?php

declare(strict_types=1);

namespace Phil\ContentTransfer;

/**
 * An address of the source site, in the fields of an item written on the target site, that the import leaves as
 * written: it still points to the source site, which the editor may want to fix.
 */
final readonly class RemainingLink
{
    public function __construct(
        public ItemRef $in,
        public string $address,
    ) {
    }
}
