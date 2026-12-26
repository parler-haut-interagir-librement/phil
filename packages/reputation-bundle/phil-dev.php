<?php

declare(strict_types=1);

/*
 * What the shared development tooling reads of this package: its paths and its exceptions to the shared
 * configurations, nothing else.
 */
return [
    'paths' => ['src'],
    'twig' => ['paths' => ['templates']],
    'docs' => ['translations' => 'blocking'],
];
