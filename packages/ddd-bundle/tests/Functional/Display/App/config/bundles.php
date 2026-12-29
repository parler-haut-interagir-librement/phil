<?php

declare(strict_types=1);

use Phil\DddBundle\PhilDddBundle;
use Phil\DddBundle\Tests\Functional\Display\App\GreetingBundle\GreetingBundle;
use Symfony\Bundle\FrameworkBundle\FrameworkBundle;
use Symfony\Bundle\TwigBundle\TwigBundle;
use Symfony\UX\StimulusBundle\StimulusBundle;

return [
    FrameworkBundle::class => ['all' => true],
    TwigBundle::class => ['all' => true],
    StimulusBundle::class => ['all' => true],
    PhilDddBundle::class => ['all' => true],
    GreetingBundle::class => ['all' => true],
];
