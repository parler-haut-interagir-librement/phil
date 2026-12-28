<?php

declare(strict_types=1);

use Doctrine\Bundle\DoctrineBundle\DoctrineBundle;
use Phil\LivePreviewBundle\PhilLivePreviewBundle;
use Phil\UxKitBundle\PhilUxKitBundle;
use Symfony\Bundle\FrameworkBundle\FrameworkBundle;
use Symfony\Bundle\SecurityBundle\SecurityBundle;
use Symfony\Bundle\TwigBundle\TwigBundle;
use Symfony\Component\AssetMapper\AssetMapperBundle;
use Symfony\UX\StimulusBundle\StimulusBundle;
use Symfony\UX\TwigComponent\TwigComponentBundle;

$full = ['test' => true, 'read' => true, 'browser' => true, 'stimulus' => true];

return [
    FrameworkBundle::class => ['all' => true],
    TwigBundle::class => ['all' => true],
    TwigComponentBundle::class => ['all' => true],
    PhilUxKitBundle::class => ['all' => true],
    SecurityBundle::class => $full,
    DoctrineBundle::class => $full,
    AssetMapperBundle::class => $full,
    StimulusBundle::class => $full,
    PhilLivePreviewBundle::class => ['all' => true],
];
