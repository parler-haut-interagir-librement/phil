<?php

declare(strict_types=1);

namespace Phil\DigitalSignage\Screen;

use Phil\DigitalSignage\Programme\Programme;

/**
 * The programme of the event, implemented by the application: usually its frab schedule read by FrabReader, kept until
 * the schedule changes.
 */
interface ProgrammeSource
{
    public function programme(): ?Programme;
}
