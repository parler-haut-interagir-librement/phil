<?php

declare(strict_types=1);

namespace Phil\DigitalSignage\Watch;

use DateTimeImmutable;
use Phil\DigitalSignage\Screen\Screen;

/**
 * Tells the team that a screen went silent, by the channel the application chooses.
 */
interface ScreenAlerts
{
    /**
     * @param DateTimeImmutable $since when the screen last asked for its page
     */
    public function silent(Screen $screen, DateTimeImmutable $since): void;
}
