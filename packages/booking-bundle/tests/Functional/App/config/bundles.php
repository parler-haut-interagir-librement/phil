<?php

declare(strict_types=1);

use Doctrine\Bundle\DoctrineBundle\DoctrineBundle;
use Phil\AnalyticsBundle\PhilAnalyticsBundle;
use Phil\BookingBundle\PhilBookingBundle;
use Phil\CommerceBundle\PhilCommerceBundle;
use Phil\CommerceStoredValueBundle\PhilCommerceStoredValueBundle;
use Phil\FormsBundle\PhilFormsBundle;
use Phil\ReservationBundle\PhilReservationBundle;
use Phil\SpamProtectionBundle\PhilSpamProtectionBundle;
use Symfony\Bundle\FrameworkBundle\FrameworkBundle;
use Symfony\Bundle\TwigBundle\TwigBundle;
use Twig\Extra\TwigExtraBundle\TwigExtraBundle;

return [
    FrameworkBundle::class => ['all' => true],
    DoctrineBundle::class => ['all' => true],
    TwigBundle::class => ['all' => true],
    TwigExtraBundle::class => ['all' => true],
    PhilReservationBundle::class => ['all' => true],
    PhilAnalyticsBundle::class => ['test' => true, 'browser' => true],
    PhilCommerceBundle::class => ['test' => true, 'browser' => true],
    PhilCommerceStoredValueBundle::class => ['test' => true, 'browser' => true],
    PhilSpamProtectionBundle::class => ['test' => true, 'browser' => true],
    PhilFormsBundle::class => ['test' => true, 'browser' => true],
    PhilBookingBundle::class => ['all' => true],
];
