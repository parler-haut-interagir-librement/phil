<?php

declare(strict_types=1);

use Doctrine\Bundle\DoctrineBundle\DoctrineBundle;
use Phil\OrganizationsBundle\PhilOrganizationsBundle;
use Phil\VerificationMarksBundle\PhilVerificationMarksBundle;
use Phil\WellKnownBundle\PhilWellKnownBundle;
use Symfony\Bundle\FrameworkBundle\FrameworkBundle;
use Symfony\Bundle\SecurityBundle\SecurityBundle;
use Symfony\Bundle\TwigBundle\TwigBundle;

return [
    FrameworkBundle::class => ['all' => true],
    DoctrineBundle::class => ['all' => true],
    SecurityBundle::class => ['all' => true],
    TwigBundle::class => ['all' => true],
    PhilVerificationMarksBundle::class => ['all' => true],
    PhilWellKnownBundle::class => ['integrations' => true],
    PhilOrganizationsBundle::class => ['integrations' => true],
];
