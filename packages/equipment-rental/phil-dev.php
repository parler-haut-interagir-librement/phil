<?php

declare(strict_types=1);

use Phil\EquipmentRental\Rental;
use Phil\EquipmentRental\RentalAvailability;
use Phil\EquipmentRental\RentalCounter;
use Phil\EquipmentRental\RentalDeposits;
use Phil\EquipmentRental\RentalDesk;
use Phil\EquipmentRental\RentalShop;

/*
 * What the shared development tooling reads of this package: its paths and its exceptions to the shared
 * configurations, nothing else.
 */
return [
    'paths' => ['src', 'tests'],
    'docs' => ['translations' => 'blocking'],
    'infection' => [
        'mutators' => [
            // Lists the code only walks through, or sorts: their keys are never read.
            'UnwrapArrayValues' => [
                'ignore' => [
                    Rental::class.'::bookings',
                    RentalAvailability::class.'::free',
                    RentalCounter::class.'::pickedOf',
                    RentalDesk::class.'::extension',
                    RentalDesk::class.'::following',
                    RentalDesk::class.'::withStatus',
                ],
                // In RentalLock, an internal class.
                'ignoreSourceCodeByRegex' => ['.*\\$locked = array_values\\(.*'],
            ],
            // Selection reads an equipment and a quantity, which the lines and the pieces of a rental have too, and makes
            // its own lines of them.
            'UnwrapArrayMap' => ['ignore' => [Rental::class.'::selection', RentalAvailability::class.'::extension']],
            // The rentals out are a set: isset() reads the key, whatever the value.
            'TrueValue' => ['ignore' => [RentalAvailability::class.'::needed', RentalAvailability::class.'::read']],
            // Noon keeps a day from being counted twice when the clocks change: any hour of the afternoon does.
            'DecrementInteger' => [
                'ignore' => [
                    RentalShop::class.'::calendarDays',
                    // The pieces short of one item are taken back on the next: the total is the same below zero.
                    RentalCounter::class.'::firstOnes',
                ],
                'ignoreSourceCodeByRegex' => [
                    // The rounds are a guard against a rule that never agrees, one more or one fewer changes nothing.
                    '.*\\$round < self::MAX_ROUNDS.*',
                    // Without a turnaround, no piece is in one: the query is only saved.
                    '.*0 === \\$seconds.*',
                ],
            ],
            'IncrementInteger' => [
                'ignore' => [RentalShop::class.'::calendarDays'],
                'ignoreSourceCodeByRegex' => [
                    // The first slot only is read, and nothing came back after this second.
                    '.*\\$bookable->slots\\(.*',
                    '.*\\$recent = Interval::ofTimestamps.*',
                ],
            ],
            'LessThan' => ['ignoreSourceCodeByRegex' => ['.*\\$round < self::MAX_ROUNDS.*']],
            'ReturnRemoval' => ['ignore' => [RentalCounter::class.'::turning']],
            // A rental is in one currency, and its settlement was saved by the lock before.
            'Coalesce' => ['ignore' => [RentalDeposits::class.'::settle']],
            'NullSafePropertyCall' => ['ignore' => [RentalDeposits::class.'::settle']],
            // A rental that starts this second is asked for now, either way.
            'GreaterThan' => ['ignore' => [RentalDesk::class.'::askedAt']],
            // The availability has refused an unknown equipment before.
            'Throw_' => ['ignore' => [RentalDesk::class.'::terms']],
        ],
    ],
];
