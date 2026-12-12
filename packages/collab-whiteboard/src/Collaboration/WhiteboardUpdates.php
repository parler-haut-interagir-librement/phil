<?php

declare(strict_types=1);

namespace Phil\CollabWhiteboard\Collaboration;

/**
 * How the participants of a board hear of what happens on it, as it happens: MercureWhiteboardUpdates sends it through
 * a Mercure hub.
 */
interface WhiteboardUpdates
{
    public function changed(Change $change): void;

    public function pointed(LaserPointer $laser): void;

    public function presented(PresenterView $view): void;
}
