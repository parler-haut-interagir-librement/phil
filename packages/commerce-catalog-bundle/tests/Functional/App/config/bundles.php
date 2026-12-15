<?php

declare(strict_types=1);

use Doctrine\Bundle\DoctrineBundle\DoctrineBundle;
use Phil\CommerceBundle\PhilCommerceBundle;
use Phil\CommerceCatalogBundle\PhilCommerceCatalogBundle;
use Phil\CustomFieldsBundle\PhilCustomFieldsBundle;
use Symfony\Bundle\FrameworkBundle\FrameworkBundle;

return [
    FrameworkBundle::class => ['all' => true],
    DoctrineBundle::class => ['all' => true],
    PhilCommerceBundle::class => ['all' => true],
    PhilCommerceCatalogBundle::class => ['all' => true],
    PhilCustomFieldsBundle::class => ['all' => true],
];
