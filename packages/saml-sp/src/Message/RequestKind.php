<?php

declare(strict_types=1);

namespace Phil\SamlSp\Message;

/**
 * What a pending request asked for, so that the response to a logout is never taken for a sign-in, nor the reverse.
 */
enum RequestKind: string
{
    case SignIn = 'sign_in';

    case Logout = 'logout';
}
