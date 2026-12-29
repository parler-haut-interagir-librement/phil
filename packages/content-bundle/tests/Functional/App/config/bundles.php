<?php

declare(strict_types=1);

use Doctrine\Bundle\DoctrineBundle\DoctrineBundle;
use Phil\ContentBundle\PhilContentBundle;
use Phil\PrivacyBundle\PhilPrivacyBundle;
use Phil\ScheduledTransitionsBundle\PhilScheduledTransitionsBundle;
use Phil\SearchBundle\PhilSearchBundle;
use Symfony\Bundle\FrameworkBundle\FrameworkBundle;
use Symfony\Bundle\SecurityBundle\SecurityBundle;
use Symfony\Bundle\TwigBundle\TwigBundle;

return [
    FrameworkBundle::class => ['all' => true],
    DoctrineBundle::class => ['all' => true],
    TwigBundle::class => ['all' => true],
    SecurityBundle::class => ['all' => true],
    PhilContentBundle::class => ['all' => true],
    PhilPrivacyBundle::class => ['all' => true],
    PhilScheduledTransitionsBundle::class => ['all' => true, 'unscheduled' => false],
    PhilSearchBundle::class => ['all' => true],
];
