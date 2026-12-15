<?php

declare(strict_types=1);

namespace Phil\AccessibilityInfo;

/**
 * How the fire alarm warns people, which CAN-ASC-5.2.1 (clause 13) asks to publish: a Deaf visitor needs to know
 * whether it flashes.
 */
enum FireAlarm: string
{
    case Audible = 'audible';
    case Visual = 'visual';
    case Tactile = 'tactile';
    case VoiceMessage = 'voice-message';
}
