<?php

declare(strict_types=1);

namespace Phil\SpeakersBundle\Domain\Enum;

/**
 * Who opens the slides of a talk: its speakers alone, or everyone once the talk is published.
 */
enum SlidesAudience: string
{
    case Speakers = 'speakers';
    case Everyone = 'everyone';
}
