<?php

declare(strict_types=1);

use Doctrine\Bundle\DoctrineBundle\DoctrineBundle;
use Phil\LocaleBundle\PhilLocaleBundle;
use Phil\PrivacyBundle\PhilPrivacyBundle;
use Phil\UxKitBundle\PhilUxKitBundle;
use Symfony\Bundle\FrameworkBundle\FrameworkBundle;
use Symfony\Bundle\SecurityBundle\SecurityBundle;
use Symfony\Bundle\TwigBundle\TwigBundle;
use Symfony\UX\TwigComponent\TwigComponentBundle;

$optional = ['all' => true, 'minimal' => false];

return [
    FrameworkBundle::class => ['all' => true],
    TwigBundle::class => ['all' => true],
    TwigComponentBundle::class => ['all' => true],
    PhilUxKitBundle::class => ['all' => true],
    SecurityBundle::class => $optional,
    DoctrineBundle::class => $optional,
    PhilPrivacyBundle::class => $optional,
    PhilLocaleBundle::class => ['all' => true],
];
