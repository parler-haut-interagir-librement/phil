<?php

declare(strict_types=1);

use Doctrine\Bundle\DoctrineBundle\DoctrineBundle;
use Phil\EditorialCalendarBundle\PhilEditorialCalendarBundle;
use Phil\PrivacyBundle\PhilPrivacyBundle;
use Phil\ScheduledTransitionsBundle\PhilScheduledTransitionsBundle;
use Phil\UxKitBundle\PhilUxKitBundle;
use Symfony\Bundle\FrameworkBundle\FrameworkBundle;
use Symfony\Bundle\SecurityBundle\SecurityBundle;
use Symfony\Bundle\TwigBundle\TwigBundle;
use Symfony\UX\TwigComponent\TwigComponentBundle;
use Twig\Extra\TwigExtraBundle\TwigExtraBundle;

$full = ['full' => true, 'browser' => true, 'checked' => true, 'named' => true];

return [
    FrameworkBundle::class => ['all' => true],
    DoctrineBundle::class => ['all' => true],
    TwigBundle::class => $full,
    TwigComponentBundle::class => $full,
    TwigExtraBundle::class => $full,
    SecurityBundle::class => $full,
    PhilUxKitBundle::class => $full,
    PhilScheduledTransitionsBundle::class => $full,
    PhilPrivacyBundle::class => $full,
    PhilEditorialCalendarBundle::class => ['all' => true],
];
