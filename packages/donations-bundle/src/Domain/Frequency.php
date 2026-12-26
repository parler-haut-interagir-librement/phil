<?php

declare(strict_types=1);

namespace Phil\DonationsBundle\Domain;

/**
 * How often a donor gives: once, or every month until the pledge is cancelled.
 */
enum Frequency: string
{
    case OneTime = 'one_time';
    case Monthly = 'monthly';
}
