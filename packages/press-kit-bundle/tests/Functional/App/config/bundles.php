<?php

declare(strict_types=1);

use Phil\PressKitBundle\PhilPressKitBundle;
use Symfony\Bundle\FrameworkBundle\FrameworkBundle;
use Symfony\Bundle\TwigBundle\TwigBundle;

return [
    FrameworkBundle::class => ['all' => true],
    TwigBundle::class => ['all' => true],
    PhilPressKitBundle::class => ['all' => true],
];
