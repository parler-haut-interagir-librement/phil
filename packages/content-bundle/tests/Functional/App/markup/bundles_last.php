<?php

declare(strict_types=1);

use Doctrine\Bundle\DoctrineBundle\DoctrineBundle;
use Phil\ContentBundle\PhilContentBundle;
use Phil\MarkupBundle\PhilMarkupBundle;
use Symfony\Bundle\FrameworkBundle\FrameworkBundle;

return [
    FrameworkBundle::class => ['all' => true],
    DoctrineBundle::class => ['all' => true],
    PhilContentBundle::class => ['all' => true],
    PhilMarkupBundle::class => ['all' => true],
];
