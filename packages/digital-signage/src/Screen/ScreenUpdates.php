<?php

declare(strict_types=1);

namespace Phil\DigitalSignage\Screen;

/**
 * Tells the screens that their content changed: MercureScreenUpdates, or another push of the application's.
 */
interface ScreenUpdates
{
    public function publish(Snapshot $snapshot): void;
}
