<?php

declare(strict_types=1);

use Doctrine\Bundle\DoctrineBundle\DoctrineBundle;
use Phil\GroupsBundle\PhilGroupsBundle;
use Phil\SpacesBundle\PhilSpacesBundle;
use Phil\UxKitBundle\PhilUxKitBundle;
use Symfony\Bundle\FrameworkBundle\FrameworkBundle;
use Symfony\Bundle\SecurityBundle\SecurityBundle;
use Symfony\Bundle\TwigBundle\TwigBundle;
use Symfony\UX\TwigComponent\TwigComponentBundle;

$full = ['test' => true, 'browser' => true, 'without_csrf' => true, 'without_pages' => true];

return [
    FrameworkBundle::class => ['all' => true],
    DoctrineBundle::class => ['bare' => true] + $full,
    TwigBundle::class => $full,
    TwigComponentBundle::class => $full,
    SecurityBundle::class => $full,
    PhilUxKitBundle::class => $full,
    PhilGroupsBundle::class => $full,
    PhilSpacesBundle::class => ['all' => true],
];
