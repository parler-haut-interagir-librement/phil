<?php

declare(strict_types=1);

namespace Phil\FraudSignals;

/**
 * Where a country of a submission comes from: what the person declared, the billing and shipping addresses, the card
 * as the payment provider reports it, and the IP address as the application geolocates it.
 */
enum CountrySource: string
{
    case Declared = 'declared';
    case Billing = 'billing';
    case Shipping = 'shipping';
    case Card = 'card';
    case Ip = 'ip';
}
