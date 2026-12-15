<?php

declare(strict_types=1);

namespace Phil\AccessibilityInfo;

/**
 * Whether a support is always there, or arranged when someone asks for it (CAN-ASC-5.2.1, clause 10: at no cost and
 * without undue delay).
 */
enum Availability: string
{
    case Provided = 'provided';
    case OnRequest = 'on-request';
}
