<?php

declare(strict_types=1);

use Doctrine\Bundle\DoctrineBundle\DoctrineBundle;
use Phil\PrivacyBundle\PhilPrivacyBundle;
use Phil\ProfilesBundle\PhilProfilesBundle;
use Phil\SpeakersBundle\PhilSpeakersBundle;
use Phil\UxKitBundle\PhilUxKitBundle;
use Symfony\Bundle\FrameworkBundle\FrameworkBundle;
use Symfony\Bundle\SecurityBundle\SecurityBundle;
use Symfony\Bundle\TwigBundle\TwigBundle;
use Symfony\UX\TwigComponent\TwigComponentBundle;
use Twig\Extra\TwigExtraBundle\TwigExtraBundle;

$full = ['test' => true, 'browser' => true, 'without_csrf' => true];

return [
    FrameworkBundle::class => ['all' => true],
    DoctrineBundle::class => ['all' => true],
    TwigBundle::class => $full,
    TwigExtraBundle::class => $full,
    TwigComponentBundle::class => $full,
    SecurityBundle::class => $full,
    PhilUxKitBundle::class => $full,
    PhilPrivacyBundle::class => $full,
    PhilProfilesBundle::class => $full,
    PhilSpeakersBundle::class => ['all' => true],
];
