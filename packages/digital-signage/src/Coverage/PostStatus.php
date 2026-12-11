<?php

declare(strict_types=1);

namespace Phil\DigitalSignage\Coverage;

enum PostStatus: string
{
    case Filled = 'filled';
    case Missing = 'missing';
    /** A critical post that still lacks volunteers: shown first. */
    case Critical = 'critical';
}
