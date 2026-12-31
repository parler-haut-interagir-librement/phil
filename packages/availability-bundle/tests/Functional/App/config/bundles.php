<?php

declare(strict_types=1);

use Doctrine\Bundle\DoctrineBundle\DoctrineBundle;
use Phil\AvailabilityBundle\PhilAvailabilityBundle;
use Phil\PrivacyBundle\PhilPrivacyBundle;
use Phil\ReservationBundle\PhilReservationBundle;
use Phil\UxKitBundle\PhilUxKitBundle;
use Symfony\Bundle\FrameworkBundle\FrameworkBundle;
use Symfony\Bundle\SecurityBundle\SecurityBundle;
use Symfony\Bundle\TwigBundle\TwigBundle;
use Symfony\UX\TwigComponent\TwigComponentBundle;

return [
    FrameworkBundle::class => ['all' => true],
    DoctrineBundle::class => ['all' => true],
    TwigBundle::class => ['all' => true],
    TwigComponentBundle::class => ['all' => true],
    SecurityBundle::class => ['all' => true],
    PhilUxKitBundle::class => ['all' => true],
    PhilReservationBundle::class => ['all' => true],
    PhilPrivacyBundle::class => ['all' => true],
    PhilAvailabilityBundle::class => ['all' => true],
];
