<?php

declare(strict_types=1);

namespace Phil\ShareLinks;

/**
 * Why a link did not open, in the order the checks run: a visitor without the password learns neither what the link
 * covers nor whether sharing was turned off.
 */
enum Refusal: string
{
    case UnknownLink = 'unknown-link';
    case Revoked = 'revoked';
    case Expired = 'expired';
    case PasswordRequired = 'password-required';
    case WrongPassword = 'wrong-password';
    case SharingDisabled = 'sharing-disabled';
    case OutsideScope = 'outside-scope';
}
