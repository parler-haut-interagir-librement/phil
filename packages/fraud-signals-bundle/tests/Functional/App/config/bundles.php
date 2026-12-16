<?php

declare(strict_types=1);

use Phil\FraudSignalsBundle\PhilFraudSignalsBundle;
use Symfony\Bundle\FrameworkBundle\FrameworkBundle;

return [
    FrameworkBundle::class => ['all' => true],
    PhilFraudSignalsBundle::class => ['all' => true],
];
