<?php

declare(strict_types=1);

namespace Phil\ShareLinks\Contract;

use SensitiveParameter;

/**
 * A `ShareLinkStore` that also renews the hash of a password, once the right password opened a link whose hash is out
 * of date. Without it the links open just as well, with the hash they have.
 */
interface RenewsPasswordHash
{
    /**
     * Writes the renewed hash in place of the current one, and touches nothing else of the link: saving the whole link
     * would undo a revocation made since it was read.
     *
     * @return bool false when the link no longer has the current hash; nothing is written then
     */
    public function renewPasswordHash(string $id, #[SensitiveParameter] string $current, #[SensitiveParameter] string $renewed): bool;
}
