<?php

declare(strict_types=1);

namespace Phil\ShareLinksBundle\Application\Event;

use Phil\ShareLinks\ShareLink;
use Phil\ShareLinks\VisitCount;

/**
 * Dispatched once when a link reaches its alert threshold: a private link opened more than expected has likely been
 * passed on, and its owner, `$link->createdBy`, is told by the application's listener.
 */
final readonly class ShareLinkThresholdReached
{
    public function __construct(
        public ShareLink $link,
        public VisitCount $visits,
    ) {
    }
}
