<?php

declare(strict_types=1);

use Phil\QrCodeBundle\PhilQrCodeBundle;
use Phil\UxKitBundle\PhilUxKitBundle;
use Symfony\Bundle\FrameworkBundle\FrameworkBundle;
use Symfony\Bundle\TwigBundle\TwigBundle;
use Symfony\UX\TwigComponent\TwigComponentBundle;
use Twig\Extra\TwigExtraBundle\TwigExtraBundle;

// The bundles of ShowcaseKernel.
return [
    FrameworkBundle::class => ['all' => true],
    TwigBundle::class => ['all' => true],
    TwigComponentBundle::class => ['all' => true],
    TwigExtraBundle::class => ['all' => true],
    PhilUxKitBundle::class => ['all' => true],
    PhilQrCodeBundle::class => ['all' => true],
];
