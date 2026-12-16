<?php

declare(strict_types=1);

use Doctrine\Bundle\DoctrineBundle\DoctrineBundle;
use Phil\CommerceBundle\PhilCommerceBundle;
use Phil\CommerceConsignmentBundle\PhilCommerceConsignmentBundle;
use Phil\CommerceLogisticsBundle\PhilCommerceLogisticsBundle;
use Phil\CommerceReturnsBundle\PhilCommerceReturnsBundle;
use Symfony\Bundle\FrameworkBundle\FrameworkBundle;

return [
    FrameworkBundle::class => ['all' => true],
    DoctrineBundle::class => ['all' => true],
    PhilCommerceBundle::class => ['all' => true],
    PhilCommerceLogisticsBundle::class => ['all' => true],
    PhilCommerceReturnsBundle::class => ['all' => true],
    PhilCommerceConsignmentBundle::class => ['all' => true],
];
