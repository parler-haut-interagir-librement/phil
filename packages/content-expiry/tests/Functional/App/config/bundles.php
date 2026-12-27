<?php

declare(strict_types=1);

use Doctrine\Bundle\DoctrineBundle\DoctrineBundle;
use Phil\AuditBundle\PhilAuditBundle;
use Phil\ContentBundle\PhilContentBundle;
use Phil\ScheduledTransitionsBundle\PhilScheduledTransitionsBundle;
use Phil\TrashBundle\PhilTrashBundle;
use Phil\UxKitBundle\PhilUxKitBundle;
use Symfony\Bundle\FrameworkBundle\FrameworkBundle;
use Symfony\Bundle\TwigBundle\TwigBundle;
use Symfony\UX\TwigComponent\TwigComponentBundle;
use Twig\Extra\TwigExtraBundle\TwigExtraBundle;

return [
    FrameworkBundle::class => ['all' => true],
    DoctrineBundle::class => ['all' => true],
    TwigBundle::class => ['all' => true],
    TwigComponentBundle::class => ['all' => true],
    TwigExtraBundle::class => ['all' => true],
    PhilUxKitBundle::class => ['all' => true],
    PhilAuditBundle::class => ['all' => true],
    PhilContentBundle::class => ['all' => true],
    PhilScheduledTransitionsBundle::class => ['all' => true],
    PhilTrashBundle::class => ['all' => true],
];
