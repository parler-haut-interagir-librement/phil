<?php

declare(strict_types=1);

use Doctrine\Bundle\DoctrineBundle\DoctrineBundle;
use Phil\PodcastBundle\PhilPodcastBundle;
use Phil\PrivacyBundle\PhilPrivacyBundle;
use Phil\UxKitBundle\PhilUxKitBundle;
use Symfony\Bundle\FrameworkBundle\FrameworkBundle;
use Symfony\Bundle\SecurityBundle\SecurityBundle;
use Symfony\Bundle\TwigBundle\TwigBundle;
use Symfony\UX\TwigComponent\TwigComponentBundle;
use Twig\Extra\TwigExtraBundle\TwigExtraBundle;

return [
    FrameworkBundle::class => ['all' => true],
    DoctrineBundle::class => ['all' => true],
    TwigBundle::class => ['full' => true],
    TwigComponentBundle::class => ['full' => true],
    TwigExtraBundle::class => ['full' => true],
    SecurityBundle::class => ['full' => true],
    PhilUxKitBundle::class => ['full' => true],
    PhilPrivacyBundle::class => ['full' => true],
    PhilPodcastBundle::class => ['all' => true],
];
