<?php

declare(strict_types=1);

use Doctrine\Bundle\DoctrineBundle\DoctrineBundle;
use Phil\CalendarBundle\PhilCalendarBundle;
use Phil\ClassifiedsBundle\PhilClassifiedsBundle;
use Phil\MediaBundle\PhilMediaBundle;
use Phil\PrivacyBundle\PhilPrivacyBundle;
use Phil\RecurrenceBundle\PhilRecurrenceBundle;
use Symfony\Bundle\FrameworkBundle\FrameworkBundle;
use Symfony\Bundle\TwigBundle\TwigBundle;

return [
    FrameworkBundle::class => ['all' => true],
    DoctrineBundle::class => ['all' => true],
    TwigBundle::class => ['all' => true],
    PhilMediaBundle::class => ['all' => true],
    PhilRecurrenceBundle::class => ['full' => true],
    PhilCalendarBundle::class => ['full' => true],
    PhilPrivacyBundle::class => ['full' => true],
    PhilClassifiedsBundle::class => ['all' => true],
];
