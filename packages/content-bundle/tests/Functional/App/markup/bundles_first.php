<?php

declare(strict_types=1);

use Doctrine\Bundle\DoctrineBundle\DoctrineBundle;
use Phil\ContentBundle\PhilContentBundle;
use Phil\HighlightBundle\PhilHighlightBundle;
use Phil\MarkupBundle\PhilMarkupBundle;
use Phil\UjoBundle\PhilUjoBundle;
use Symfony\Bundle\FrameworkBundle\FrameworkBundle;

return [
    FrameworkBundle::class => ['all' => true],
    DoctrineBundle::class => ['all' => true],
    PhilMarkupBundle::class => ['markup_first' => true, 'markup_code' => true],
    PhilContentBundle::class => ['all' => true],
    PhilUjoBundle::class => ['ujo_code' => true],
    PhilHighlightBundle::class => ['markup_code' => true, 'ujo_code' => true],
];
