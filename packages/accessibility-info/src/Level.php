<?php

declare(strict_types=1);

namespace Phil\AccessibilityInfo;

/**
 * The summary of wheelchair access, with OpenStreetMap's three values of `wheelchair=*`. The measurements stay beside
 * it, so that each visitor judges by their own needs.
 */
enum Level: string
{
    case Yes = 'yes';
    case Limited = 'limited';
    case No = 'no';
}
