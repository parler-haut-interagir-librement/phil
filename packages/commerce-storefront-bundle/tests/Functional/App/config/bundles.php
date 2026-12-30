<?php

declare(strict_types=1);

use Doctrine\Bundle\DoctrineBundle\DoctrineBundle;
use Phil\CommerceBundle\PhilCommerceBundle;
use Phil\CommerceCatalogBundle\PhilCommerceCatalogBundle;
use Phil\CommerceLogisticsBundle\PhilCommerceLogisticsBundle;
use Phil\CommerceStorefrontBundle\PhilCommerceStorefrontBundle;
use Phil\CommerceStorefrontBundle\Tests\Functional\App\TestKernel;
use Phil\CommerceWholesaleBundle\PhilCommerceWholesaleBundle;
use Symfony\Bundle\FrameworkBundle\FrameworkBundle;
use Symfony\Bundle\SecurityBundle\SecurityBundle;
use Symfony\Bundle\TwigBundle\TwigBundle;
use Symfony\UX\LiveComponent\LiveComponentBundle;
use Symfony\UX\StimulusBundle\StimulusBundle;
use Symfony\UX\TwigComponent\TwigComponentBundle;
use Twig\Extra\TwigExtraBundle\TwigExtraBundle;

return [
    FrameworkBundle::class => ['all' => true],
    DoctrineBundle::class => ['all' => true],
    SecurityBundle::class => ['all' => true],
    TwigBundle::class => ['all' => true],
    TwigExtraBundle::class => ['all' => true],
    StimulusBundle::class => ['all' => true],
    TwigComponentBundle::class => ['all' => true],
    LiveComponentBundle::class => ['all' => true],
    PhilCommerceBundle::class => ['all' => true],
    PhilCommerceCatalogBundle::class => ['all' => true],
    PhilCommerceLogisticsBundle::class => [TestKernel::STOCKED => true],
    PhilCommerceWholesaleBundle::class => [TestKernel::WHOLESALE => true],
    PhilCommerceStorefrontBundle::class => ['all' => true],
];
