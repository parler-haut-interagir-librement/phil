<?php

declare(strict_types=1);

namespace Phil\SmsBundle\Domain;

enum ConsentStatus: string
{
    case OptedIn = 'opted_in';
    case OptedOut = 'opted_out';
}
