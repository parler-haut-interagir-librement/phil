<?php

declare(strict_types=1);

use Doctrine\Bundle\DoctrineBundle\DoctrineBundle;
use Phil\EditLockBundle\PhilEditLockBundle;
use Phil\WikiBundle\PhilWikiBundle;
use Symfony\Bundle\FrameworkBundle\FrameworkBundle;

return [
    FrameworkBundle::class => ['all' => true],
    DoctrineBundle::class => ['all' => true],
    PhilEditLockBundle::class => ['all' => true],
    PhilWikiBundle::class => ['all' => true],
];
