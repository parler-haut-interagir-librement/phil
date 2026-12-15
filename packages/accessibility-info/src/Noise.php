<?php

declare(strict_types=1);

namespace Phil\AccessibilityInfo;

/**
 * How loud the place usually is.
 */
enum Noise: string
{
    case Quiet = 'quiet';
    case Moderate = 'moderate';
    case Loud = 'loud';
    case Varies = 'varies';
}
