<?php

declare(strict_types=1);

use Doctrine\Bundle\DoctrineBundle\DoctrineBundle;
use Phil\AddressBundle\PhilAddressBundle;
use Phil\ContactBundle\PhilContactBundle;
use Phil\ContentBundle\PhilContentBundle;
use Phil\DirectoryBundle\PhilDirectoryBundle;
use Phil\GeoBundle\PhilGeoBundle;
use Phil\ModerationBundle\PhilModerationBundle;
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
    PhilContentBundle::class => ['all' => true],
    PhilContactBundle::class => ['all' => true],
    PhilAddressBundle::class => ['all' => true],
    PhilGeoBundle::class => ['all' => true],
    PhilModerationBundle::class => ['all' => true],
    PhilDirectoryBundle::class => ['all' => true],
];
