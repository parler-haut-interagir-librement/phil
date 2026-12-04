<?php

declare(strict_types=1);

use Phil\FieldLayoutBundle\PhilFieldLayoutBundle;
use Symfony\Bundle\FrameworkBundle\FrameworkBundle;
use Symfony\Bundle\TwigBundle\TwigBundle;

return [
    FrameworkBundle::class => ['all' => true],
    TwigBundle::class => ['all' => true],
    PhilFieldLayoutBundle::class => ['all' => true],
];
