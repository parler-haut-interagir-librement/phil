<?php

declare(strict_types=1);

namespace Phil\AccountLifecycle;

/**
 * Where an inactive account stands once warned. An active account has no lifecycle state at all.
 */
enum Stage: string
{
    // Warned, or silently on its way when no notice could reach it; still usable.
    case Warned = 'warned';

    // Deactivated before the end of its notice; reactivated by any activity until it is erased.
    case Deactivated = 'deactivated';

    // Its erasure has started: no activity, exemption or keep-alive link can bring it back any more.
    case Erasing = 'erasing';
}
