<?php

declare(strict_types=1);

use Phil\UxKitBundle\PhilUxKitBundle;
use Phil\UxKitBundle\Tests\Functional\App\PollsBundle;
use Symfony\Bundle\FrameworkBundle\FrameworkBundle;
use Symfony\Bundle\TwigBundle\TwigBundle;
use Symfony\UX\TwigComponent\TwigComponentBundle;

// The bundles of PollsKernel.
return [
    FrameworkBundle::class => ['all' => true],
    TwigBundle::class => ['all' => true],
    TwigComponentBundle::class => ['all' => true],
    PhilUxKitBundle::class => ['all' => true],
    PollsBundle::class => ['all' => true],
];
