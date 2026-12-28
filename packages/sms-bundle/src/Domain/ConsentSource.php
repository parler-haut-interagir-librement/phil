<?php

declare(strict_types=1);

namespace Phil\SmsBundle\Domain;

/**
 * Where a change of consent came from: a keyword the recipient texted, a report of the provider, the application, or an
 * erasure request of the person.
 */
enum ConsentSource: string
{
    case Keyword = 'keyword';
    case ProviderReport = 'provider_report';
    case Application = 'application';
    case Erasure = 'erasure';
}
