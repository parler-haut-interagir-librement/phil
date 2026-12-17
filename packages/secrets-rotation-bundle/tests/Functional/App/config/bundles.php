<?php

declare(strict_types=1);

use Phil\SecretsRotationBundle\PhilSecretsRotationBundle;
use Symfony\Bundle\FrameworkBundle\FrameworkBundle;

return [
    FrameworkBundle::class => ['all' => true],
    PhilSecretsRotationBundle::class => ['all' => true],
];
