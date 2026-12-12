<?php

declare(strict_types=1);

namespace Phil\CollabWhiteboard\Tests\Support;

use Phil\CollabWhiteboard\Collaboration\Change;
use Phil\CollabWhiteboard\Collaboration\LaserPointer;
use Phil\CollabWhiteboard\Collaboration\PresenterView;
use Phil\CollabWhiteboard\Collaboration\WhiteboardUpdates;

/**
 * Keeps what a board told its participants, in order.
 */
final class RecordedUpdates implements WhiteboardUpdates
{
    /** @var list<Change|LaserPointer|PresenterView> */
    public array $sent = [];

    public function changed(Change $change): void
    {
        $this->sent[] = $change;
    }

    public function pointed(LaserPointer $laser): void
    {
        $this->sent[] = $laser;
    }

    public function presented(PresenterView $view): void
    {
        $this->sent[] = $view;
    }
}
