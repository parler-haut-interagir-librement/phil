<?php

declare(strict_types=1);

namespace Phil\IdentityProviderBundle\Application\Activity;

/**
 * The three groups of the recent activity page: how the account was signed in to, the devices and methods that can
 * sign in to it, and the changes an attacker who got in would make first.
 */
enum ActivityKind: string
{
    case SignIn = 'sign_in';
    case Device = 'device';
    case Change = 'change';
}
