<?php

declare(strict_types=1);

use Phil\EquipmentRentalBundle\Infrastructure\Dbal\DbalAccessories;
use Phil\EquipmentRentalBundle\Infrastructure\Dbal\DbalEquipments;
use Phil\EquipmentRentalBundle\Infrastructure\Dbal\DbalKits;
use Phil\EquipmentRentalBundle\Infrastructure\Dbal\DbalRentalDirectory;
use Phil\EquipmentRentalBundle\Infrastructure\Dbal\DbalRentals;
use Phil\EquipmentRentalBundle\Infrastructure\Dbal\DbalRenterRecords;
use Phil\EquipmentRentalBundle\Infrastructure\DependencyInjection\RentalPass;

/*
 * What the shared development tooling reads of this package: its paths and its exceptions to the shared
 * configurations, nothing else.
 */
return [
    'paths' => ['src', 'tests'],
    'deptrac' => [
        // The wiring registers the integrations, each only when its package is installed.
        'integrations' => ['Integration', 'Infrastructure/DependencyInjection'],
    ],
    'docs' => ['public' => true, 'translations' => 'blocking'],
    'infection' => [
        'mutators' => [
            // The rows of Doctrine are a list already: array_values() says so to PHPStan. The two filters keep all the
            // rows of SQLite; MySQL alone finds a value with a space at its end, in the tests Infection does not run.
            'UnwrapArrayValues' => [
                'ignore' => [
                    DbalEquipments::class.'::page',
                    DbalKits::class.'::page',
                    DbalRentalDirectory::class.'::ofHolder',
                    DbalRentals::class.'::ofReference',
                    DbalRenterRecords::class.'::ready',
                ],
                // In RentalReader and Writer, two internal classes.
                'ignoreSourceCodeByRegex' => ['.*array_values\\(\\$query->fetchAllAssociative.*', '.*array_values\\(self::types.*'],
            ],
            'UnwrapArrayFilter' => ['ignore' => [DbalRentalDirectory::class.'::ofHolder', DbalRentals::class.'::ofReference']],
            // SQLite gives its integers as integers, and binds a boolean as one; another driver may not.
            'UnwrapArrayMap' => ['ignore' => [DbalRentals::class.'::saveLines']],
            'CastInt' => ['ignore' => [DbalAccessories::class.'::save', DbalRentals::class.'::values', DbalRenterRecords::class.'::redact']],
            // These returns only save work: no piece to add, and services already removed.
            'ReturnRemoval' => ['ignore' => [DbalRentals::class.'::added', RentalPass::class.'::pages']],
            'DecrementInteger' => [
                'ignoreSourceCodeByRegex' => [
                    // The keys of a list that is joined are never read.
                    '.*array_fill\\(0, .*',
                    // An offset below zero is read as zero.
                    '.*int \\$offset = 0\\).*',
                    // No step of 29 minutes goes a whole number of times in a day.
                    '\\s*->min\\(30\\)\\s*',
                ],
            ],
            'IncrementInteger' => [
                // Nor one of 1441 minutes.
                'ignoreSourceCodeByRegex' => ['.*array_fill\\(0, .*', '\\s*->max\\(1440\\)\\s*'],
            ],
        ],
    ],
];
