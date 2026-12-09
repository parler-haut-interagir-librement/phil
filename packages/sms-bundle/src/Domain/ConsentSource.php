<?php

declare(strict_types=1);

namespace Phil\SmsBundle\Domain;

/**
 * Where a change of consent came from: a keyword the recipient texted, a report of the provider, or the application.
 */
enum ConsentSource: string
{
    case Keyword = 'keyword';
    case ProviderReport = 'provider_report';
    case Application = 'application';
}
