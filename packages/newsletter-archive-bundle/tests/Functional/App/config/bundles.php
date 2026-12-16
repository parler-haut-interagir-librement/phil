<?php

declare(strict_types=1);

use Doctrine\Bundle\DoctrineBundle\DoctrineBundle;
use Phil\NewsletterArchiveBundle\PhilNewsletterArchiveBundle;
use Phil\NewsletterBundle\PhilNewsletterBundle;
use Symfony\Bundle\FrameworkBundle\FrameworkBundle;
use Symfony\Bundle\SecurityBundle\SecurityBundle;
use Symfony\Bundle\TwigBundle\TwigBundle;

return [
    FrameworkBundle::class => ['all' => true],
    DoctrineBundle::class => ['all' => true],
    TwigBundle::class => ['all' => true],
    SecurityBundle::class => ['all' => true],
    PhilNewsletterBundle::class => ['all' => true],
    PhilNewsletterArchiveBundle::class => ['all' => true],
];
