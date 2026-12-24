<?php

declare(strict_types=1);

namespace Phil\AuditBundle\Domain\Contract;

use Phil\AuditBundle\Domain\Chain\Anchor;
use Phil\AuditBundle\Domain\Exception\UnreadableAnchors;

/**
 * Reads back the anchors an `AnchorWriter` wrote, for verification.
 */
interface AnchorReader
{
    /**
     * @return list<Anchor> the anchors of the segment, oldest first
     *
     * @throws UnreadableAnchors when the anchors cannot all be read: a list cut short would hide a trail rewritten
     */
    public function anchors(string $segment): array;
}
