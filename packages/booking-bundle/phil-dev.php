<?php

declare(strict_types=1);

use Phil\BookingBundle\Application\AppointmentCalendar;
use Phil\BookingBundle\Application\Appointments;
use Phil\BookingBundle\Application\GuestBookings;
use Phil\BookingBundle\Domain\Model\GuestAppointment;
use Phil\BookingBundle\Infrastructure\Doctrine\DoctrineBookingLinkRepository;
use Phil\BookingBundle\Infrastructure\Doctrine\DoctrineTimeProposalRepository;
use Phil\BookingBundle\Infrastructure\Http\BookingController;

/*
 * What the shared development tooling reads of this package: its paths and its exceptions to the shared
 * configurations, nothing else.
 */
return [
    'paths' => ['src', 'tests', 'config'],
    'deptrac' => [
        // The repositories and the ledger of the packages read and write through Doctrine.
        'allow' => ['^Doctrine\\\\DBAL\\\\.*', '^Doctrine\\\\ORM\\\\.*'],
    ],
    'twig' => ['paths' => ['templates']],
    'phpstan' => [
        // The fuzz targets run inside nikic/php-fuzzer, which gives them `$config`; PHPStan knows neither.
        'excludePaths' => ['tests/Fuzz/*'],
    ],
    'fuzz' => [
        // Any sessions of one plan: shortages only past the rooms planned, room time between the longest and the sum.
        'targets' => [
            'booking-planning' => 'tests/Fuzz/planning.php',
        ],
        'corpus' => 'tests/Fuzz/corpus',
    ],
    'infection' => [
        'mutators' => [
            // Two engagements that only touch add up to the same seconds merged or apart: `<` and `<=` are equivalent.
            'LessThanOrEqualTo' => [
                'ignoreSourceCodeByRegex' => ['if \\(null !== \\$last && \\$engagement->interval->from <= \\$merged\\[\\$last\\]\\[1\\]\\) \\{'],
            ],
            // `preg_replace()` returns null only for a pattern that is wrong; `executeStatement()` returns an int here, and
            // a number of digits alone compares as its integer.
            'CastString' => ['ignore' => [AppointmentCalendar::class.'::text']],
            'CastInt' => ['ignore' => [DoctrineBookingLinkRepository::class.'::take', DoctrineTimeProposalRepository::class.'::claim', BookingController::class.'::start']],
            // A step is a minute at least: 0 is never the greater. A sequence under 0 is written 0.
            'DecrementInteger' => ['ignore' => [AppointmentCalendar::class.'::file', Appointments::class.'::assertOffered']],
            // The amount and the currency of a deposit are always kept together.
            'LogicalOr' => ['ignore' => [GuestAppointment::class.'::deposit']],
            // Without questions, no appointment has an entry to withdraw.
            'NullSafeMethodCall' => ['ignore' => [GuestBookings::class.'::giveUp']],
        ],
    ],
    'docs' => ['public' => true, 'translations' => 'blocking'],
];
