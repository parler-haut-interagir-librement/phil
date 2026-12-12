<?php

declare(strict_types=1);

namespace Phil\PressAccreditation;

/**
 * What a person accredited does at the event: what their badge says, and what the organiser may set a capacity for,
 * such as the places in the photographers' pit.
 */
enum Role: string
{
    case Reporter = 'reporter';
    case Photographer = 'photographer';
    case Videographer = 'videographer';
    case Audio = 'audio';
    case Creator = 'creator';
}
