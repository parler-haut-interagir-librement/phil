<?php

declare(strict_types=1);

use Phil\CarpoolBundle\Application\CarpoolBoard;
use Phil\CarpoolBundle\Application\Seats;
use Phil\CarpoolBundle\Domain\Model\Area;
use Phil\CarpoolBundle\Domain\Text;
use Phil\CarpoolBundle\Infrastructure\DependencyInjection\CarpoolServices;
use Phil\CarpoolBundle\Infrastructure\Doctrine\DoctrineCarpoolRepository;
use Phil\CarpoolBundle\Infrastructure\Notifications\CarpoolNotifier;

/*
 * What the shared development tooling reads of this package: its paths and its exceptions to the shared
 * configurations, nothing else.
 */
return [
    'paths' => ['src', 'tests', 'config'],
    'twig' => ['paths' => ['templates']],
    'deptrac' => [
        // The repository queries through the Doctrine ORM, under the lock of Doctrine DBAL.
        'allow' => ['^Doctrine\\\\DBAL\\\\.*', '^Doctrine\\\\ORM\\\\.*'],
    ],
    'infection' => [
        'mutators' => [
            // A page 0, the default of the mutant, is read as the first one, as any page under it.
            'DecrementInteger' => ['ignore' => [CarpoolBoard::class.'::search', CarpoolBoard::class.'::team']],
            // Doctrine reads the identifier of an entity given as a parameter: the same rides are found.
            'UnwrapArrayMap' => ['ignore' => [CarpoolBoard::class.'::requests', Seats::class.'::ask']],
            // The latitude and the longitude are always kept together; Twig and Symfony Security are always both there
            // in the tests.
            'LogicalOr' => ['ignore' => [Area::class.'::coordinates', CarpoolServices::class.'::pages']],
            // No time zone has a name of exactly 64 bytes: both refuse it.
            'GreaterThan' => ['ignore' => [Text::class.'::timezone']],
            // The first spares a query that finds nothing; the second one that only PostgreSQL refuses, which the
            // integration suite checks.
            'ReturnRemoval' => ['ignore' => [DoctrineCarpoolRepository::class.'::requestsFor', DoctrineCarpoolRepository::class.'::one']],
            // Doctrine refreshes as soon as the hint is set, whatever its value.
            'TrueValue' => ['ignore' => [DoctrineCarpoolRepository::class.'::one', DoctrineCarpoolRepository::class.'::all', DoctrineCarpoolRepository::class.'::eventOf']],
            // The notifier only receives the events of its own list: the search always finds a string.
            'CastString' => ['ignore' => [CarpoolNotifier::class.'::__invoke']],
        ],
    ],
    'docs' => ['public' => true, 'translations' => 'blocking'],
];
