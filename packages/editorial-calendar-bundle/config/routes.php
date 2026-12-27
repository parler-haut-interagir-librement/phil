<?php

declare(strict_types=1);

use Phil\EditorialCalendarBundle\Application\EditorialFeeds;
use Phil\EditorialCalendarBundle\Infrastructure\Http\BatchController;
use Phil\EditorialCalendarBundle\Infrastructure\Http\CalendarController;
use Phil\EditorialCalendarBundle\Infrastructure\Http\FeedController;
use Phil\EditorialCalendarBundle\Infrastructure\Http\FeedFileController;
use Phil\EditorialCalendarBundle\Infrastructure\Http\ItemController;
use Symfony\Component\Routing\Loader\Configurator\RoutingConfigurator;
use Symfony\Component\Routing\Requirement\Requirement;

/*
 * The pages of the bundle, imported under a prefix of the application's choice:
 *
 *     phil_editorial_calendar:
 *         resource: '@PhilEditorialCalendarBundle/config/routes.php'
 *         prefix: /admin/calendar
 */
return static function (RoutingConfigurator $routes): void {
    $routes->add('phil_editorial_calendar', '')
        ->controller([CalendarController::class, 'calendar'])
        ->methods(['GET']);
    $routes->add('phil_editorial_move', '/move')
        ->controller([CalendarController::class, 'move'])
        ->methods(['POST']);
    $routes->add('phil_editorial_unplaced', '/unplaced')
        ->controller([CalendarController::class, 'unplaced'])
        ->methods(['GET']);
    $routes->add('phil_editorial_item_new', '/items/new')
        ->controller([ItemController::class, 'create'])
        ->methods(['GET', 'POST']);
    $routes->add('phil_editorial_item', '/items/{id}')
        ->controller([ItemController::class, 'item'])
        ->requirements(['id' => Requirement::UUID])
        ->methods(['GET', 'POST']);
    $routes->add('phil_editorial_batches', '/batches')
        ->controller([BatchController::class, 'batches'])
        ->methods(['GET']);
    $routes->add('phil_editorial_batch', '/batches/{id}')
        ->controller([BatchController::class, 'batch'])
        ->requirements(['id' => Requirement::UUID])
        ->methods(['GET', 'POST']);
    $routes->add('phil_editorial_feed', '/feed')
        ->controller(FeedController::class)
        ->methods(['GET', 'POST']);
    $routes->add('phil_editorial_feed_file', '/feed/{secret}.ics')
        ->controller(FeedFileController::class)
        ->requirements(['secret' => EditorialFeeds::PATTERN])
        ->methods(['GET']);
};
