<?php

declare(strict_types=1);

namespace Phil\CarpoolBundle\Domain\Enum;

/**
 * Which way a ride goes.
 */
enum Direction: string
{
    case ToEvent = 'to_event';
    case FromEvent = 'from_event';

    public function translationKey(): string
    {
        return 'direction.'.$this->value;
    }
}
