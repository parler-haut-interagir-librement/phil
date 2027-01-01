<?php

declare(strict_types=1);

use Doctrine\Bundle\DoctrineBundle\DoctrineBundle;
use Phil\ContentBundle\PhilContentBundle;
use Phil\SearchBundle\PhilSearchBundle;
use Phil\TenancyBundle\PhilTenancyBundle;
use Symfony\Bundle\FrameworkBundle\FrameworkBundle;
use Symfony\Bundle\TwigBundle\TwigBundle;

return [
    FrameworkBundle::class => ['all' => true],
    DoctrineBundle::class => ['all' => true],
    TwigBundle::class => ['all' => true],
    PhilContentBundle::class => ['all' => true],
    PhilSearchBundle::class => ['all' => true],
    PhilTenancyBundle::class => ['all' => true],
];
