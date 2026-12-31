<?php

declare(strict_types=1);

namespace Phil\AvailabilityBundle\Infrastructure\Form;

/**
 * What the form of the special dates holds. Days are `Y-m-d`; without a last one, the first is alone.
 */
final class SpecialDatesInput
{
    public ?string $firstDay = null;

    public ?string $lastDay = null {
        set => '' === $value ? null : $value;
    }

    public bool $closed = false;

    /** As people type them: `09:00-12:00, 13:00-17:00`. */
    public ?string $hours = null;
}
