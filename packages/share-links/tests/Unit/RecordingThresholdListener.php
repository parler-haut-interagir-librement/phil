<?php

declare(strict_types=1);

namespace Phil\ShareLinks\Tests\Unit;

use Override;
use Phil\ShareLinks\Contract\ThresholdListener;
use Phil\ShareLinks\ShareLink;
use Phil\ShareLinks\VisitCount;

final class RecordingThresholdListener implements ThresholdListener
{
    /** @var list<array{ShareLink, VisitCount}> */
    private array $alerts = [];

    #[Override]
    public function thresholdReached(ShareLink $link, VisitCount $visits): void
    {
        $this->alerts[] = [$link, $visits];
    }

    /**
     * @return list<array{ShareLink, VisitCount}> each alert, in the order it was given
     */
    public function alerts(): array
    {
        return $this->alerts;
    }
}
