<?php

declare(strict_types=1);

namespace Phil\ShareLinksBundle\Infrastructure\EventDispatcher;

use Override;
use Phil\ShareLinks\Contract\ThresholdListener;
use Phil\ShareLinks\ShareLink;
use Phil\ShareLinks\VisitCount;
use Phil\ShareLinksBundle\Application\Event\ShareLinkThresholdReached;
use Psr\EventDispatcher\EventDispatcherInterface;

/**
 * Hands the alert of a link to the application as a ShareLinkThresholdReached event.
 */
final readonly class DispatchingThresholdListener implements ThresholdListener
{
    public function __construct(
        private EventDispatcherInterface $events,
    ) {
    }

    #[Override]
    public function thresholdReached(ShareLink $link, VisitCount $visits): void
    {
        $this->events->dispatch(new ShareLinkThresholdReached($link, $visits));
    }
}
