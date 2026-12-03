<?php

declare(strict_types=1);

use Doctrine\Bundle\DoctrineBundle\DoctrineBundle;
use Phil\TenancyBundle\PhilTenancyBundle;
use Symfony\Bundle\FrameworkBundle\FrameworkBundle;
use Symfony\Component\KeyManagement\KeyManagementBundle;

return [
    FrameworkBundle::class => ['all' => true],
    DoctrineBundle::class => ['all' => true],
    KeyManagementBundle::class => ['all' => true],
    PhilTenancyBundle::class => ['all' => true],
];
