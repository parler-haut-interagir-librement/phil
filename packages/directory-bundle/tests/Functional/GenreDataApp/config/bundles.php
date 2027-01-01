<?php

declare(strict_types=1);

use Doctrine\Bundle\DoctrineBundle\DoctrineBundle;
use Phil\AddressBundle\PhilAddressBundle;
use Phil\ContactBundle\PhilContactBundle;
use Phil\ContentBundle\PhilContentBundle;
use Phil\CustomFieldsBundle\PhilCustomFieldsBundle;
use Phil\DirectoryBundle\PhilDirectoryBundle;
use Phil\DirectoryBundle\Tests\Functional\GenreDataApp\TestKernel;
use Phil\GeoBundle\PhilGeoBundle;
use Phil\MoneyBundle\PhilMoneyBundle;
use Phil\OpeningHoursBundle\PhilOpeningHoursBundle;
use Phil\ScheduledTransitionsBundle\PhilScheduledTransitionsBundle;
use Phil\SearchBundle\PhilSearchBundle;
use Phil\TaxonomyBundle\PhilTaxonomyBundle;
use Symfony\Bundle\FrameworkBundle\FrameworkBundle;
use Symfony\Bundle\TwigBundle\TwigBundle;

return [
    FrameworkBundle::class => ['all' => true],
    DoctrineBundle::class => ['all' => true],
    TwigBundle::class => ['all' => true],
    PhilContentBundle::class => ['all' => true],
    PhilContactBundle::class => ['all' => true],
    PhilAddressBundle::class => ['all' => true],
    PhilGeoBundle::class => ['all' => true],
    PhilCustomFieldsBundle::class => ['all' => true],
    PhilTaxonomyBundle::class => ['all' => true],
    PhilOpeningHoursBundle::class => ['all' => true],
    PhilMoneyBundle::class => ['all' => true],
    PhilScheduledTransitionsBundle::class => [TestKernel::SCHEDULED => true],
    PhilSearchBundle::class => [TestKernel::SCHEDULED => true],
    PhilDirectoryBundle::class => ['all' => true],
];
