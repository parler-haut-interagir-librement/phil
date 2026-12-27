<?php

declare(strict_types=1);

use Phil\EditorialCalendarBundle\Application\CalendarPages;
use Phil\EditorialCalendarBundle\Application\EditorialPlanner;
use Phil\EditorialCalendarBundle\Application\LocalTime;
use Phil\EditorialCalendarBundle\Application\Publications;
use Phil\EditorialCalendarBundle\Application\View\CalendarPage;
use Phil\EditorialCalendarBundle\Infrastructure\DependencyInjection\EditorialCalendarServices;
use Phil\EditorialCalendarBundle\Infrastructure\Doctrine\DoctrineCalendarRepository;
use Phil\EditorialCalendarBundle\Infrastructure\Doctrine\LockedCalendar;
use Phil\EditorialCalendarBundle\Infrastructure\Http\ItemController;

/*
 * What the shared development tooling reads of this package: its paths and its exceptions to the shared
 * configurations, nothing else.
 */
return [
    'paths' => ['src', 'tests'],
    'deptrac' => [
        // The directories that use a package the application may not have, and the one that registers them.
        'integrations' => ['Infrastructure/DependencyInjection', 'Infrastructure/Privacy', 'Infrastructure/ScheduledTransitions'],
    ],
    'twig' => ['paths' => ['templates']],
    'docs' => ['public' => true, 'translations' => 'blocking'],
    'infection' => [
        'mutators' => [
            // PHP counts digits as the number they are.
            'CastInt' => ['ignore' => [CalendarPages::class.'::bounds', CalendarPage::class.'::firstColumn', LocalTime::class.'::isKept']],
            // Whichever comes first, two moments differ.
            'Spaceship' => ['ignore' => [EditorialPlanner::class.'::edit']],
            // An item alone has one event.
            'ArrayOneItem' => ['ignore' => [Publications::class.'::applyItem']],
            // Arguments given one by one are a list already.
            'UnwrapArrayValues' => ['ignore' => [EditorialCalendarServices::class.'::references']],
            // A batch given to a query is read by its identifier.
            'UnwrapArrayMap' => ['ignore' => [DoctrineCalendarRepository::class.'::between']],
            // How many batches are read at a time, and how many more rows than asked tell that there are some.
            'DecrementInteger' => ['ignore' => [DoctrineCalendarRepository::class.'::itemsOfAll']],
            'IncrementInteger' => ['ignore' => [DoctrineCalendarRepository::class.'::itemsOfAll', DoctrineCalendarRepository::class.'::within']],
            'UnwrapArrayChunk' => ['ignore' => [DoctrineCalendarRepository::class.'::itemsOfAll']],
            // Doctrine refreshes as soon as the hint is set, whatever its value.
            'TrueValue' => ['ignore' => [LockedCalendar::class.'::rows']],
            // The batch of an item gone between two reads: the planner then finds the item changed.
            'NullSafeMethodCall' => ['ignore' => [ItemController::class.'::act']],
        ],
    ],
];
