<?php

declare(strict_types=1);

use Doctrine\Bundle\DoctrineBundle\DoctrineBundle;
use Phil\ModerationBundle\PhilModerationBundle;
use Phil\PrivacyBundle\PhilPrivacyBundle;
use Phil\QaBundle\PhilQaBundle;
use Phil\ReputationBundle\PhilReputationBundle;
use Phil\TrustLevelsBundle\PhilTrustLevelsBundle;
use Phil\UxKitBundle\PhilUxKitBundle;
use Symfony\Bundle\FrameworkBundle\FrameworkBundle;
use Symfony\Bundle\SecurityBundle\SecurityBundle;
use Symfony\Bundle\TwigBundle\TwigBundle;
use Symfony\UX\TwigComponent\TwigComponentBundle;

$full = ['test' => true, 'browser' => true];

return [
    FrameworkBundle::class => ['all' => true],
    DoctrineBundle::class => $full,
    TwigBundle::class => $full,
    TwigComponentBundle::class => $full,
    SecurityBundle::class => $full,
    PhilUxKitBundle::class => $full,
    // Before the bundle, and after it: the order changes nothing.
    PhilQaBundle::class => $full,
    PhilReputationBundle::class => ['all' => true],
    PhilTrustLevelsBundle::class => $full,
    PhilModerationBundle::class => $full,
    PhilPrivacyBundle::class => $full,
];
