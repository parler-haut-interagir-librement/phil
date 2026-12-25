<?php

declare(strict_types=1);

namespace Phil\ErrorTrackingBundle\Application;

use Closure;
use Override;
use Phil\ErrorTracking\Contract\CaptureThrottle;
use Phil\ErrorTracking\Contract\GroupAlerter;
use Phil\ErrorTracking\ErrorGroup;
use Phil\ErrorTracking\Occurrence;

/**
 * The alerter of the tracker, with a bound on the new groups the browsers' reports announce, all clients together:
 * anyone may post reports, each with another message, from many addresses. Past the bound the group is kept and shown,
 * and no alert leaves; refusing the report instead would let one client silence the errors of the others. Every other
 * alert passes.
 */
final class BrowserAlerts implements GroupAlerter
{
    public const string KEY = 'new_groups';

    private bool $browser = false;

    public function __construct(
        private readonly GroupAlerter $alerter,
        private readonly CaptureThrottle $throttle,
    ) {
    }

    /**
     * Runs the capture of a browser's report under the bound.
     *
     * @param Closure(): void $capture
     */
    public function bounded(Closure $capture): void
    {
        $this->browser = true;

        try {
            $capture();
        } finally {
            $this->browser = false;
        }
    }

    #[Override]
    public function alert(ErrorGroup $group, Occurrence $occurrence): void
    {
        if ($this->browser && Occurrence::First === $occurrence && !$this->throttle->allow(self::KEY)) {
            return;
        }

        $this->alerter->alert($group, $occurrence);
    }
}
