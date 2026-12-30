<?php

declare(strict_types=1);

namespace Phil\ShareLinks\Contract;

use DateTimeImmutable;

/**
 * A `ShareLinkStore` that writes the alert and the revocation of a link each on its own, in one conditional write. Saving
 * the whole link instead can undo a revocation made since it was read: every store shared by several processes needs it.
 */
interface MarksShareLinks
{
    /**
     * Records the alert of a link neither alerted nor revoked, and touches nothing else of it.
     *
     * @return bool false when nothing was written: the link was alerted or revoked meanwhile, or is gone
     */
    public function markAlerted(string $id, DateTimeImmutable $at): bool;

    /**
     * Records the revocation of a link not revoked yet, and touches nothing else of it.
     *
     * @return bool false when nothing was written: the link was revoked meanwhile, or is gone
     */
    public function markRevoked(string $id, string $by, DateTimeImmutable $at): bool;
}
