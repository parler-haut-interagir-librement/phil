<?php

declare(strict_types=1);

namespace Phil\IdentityClientBundle\Application\Event;

enum LocalSessionEndReason: string
{
    case ProviderLogout = 'provider_logout';
    case LifetimeExceeded = 'lifetime_exceeded';
    case AssuranceNotReached = 'assurance_not_reached';
    case ReplayFloor = 'replay_floor';
    case DelegationRefused = 'delegation_refused';
}
