<?php

declare(strict_types=1);

use Phil\CuratedListsBundle\Infrastructure\Http\AddToListController;
use Phil\CuratedListsBundle\Infrastructure\Http\EntryController;
use Phil\CuratedListsBundle\Infrastructure\Http\ExportController;
use Phil\CuratedListsBundle\Infrastructure\Http\ListController;
use Phil\CuratedListsBundle\Infrastructure\Http\ListsController;
use Phil\CuratedListsBundle\Infrastructure\Http\ListsOfItemController;
use Symfony\Component\Routing\Loader\Configurator\RoutingConfigurator;

/*
 * The pages of the lists, imported by the application under the prefix of its choice. The page of a list, its exports
 * and "In these lists" answer visitors too: leave them open in the firewall, the pages check the rest.
 *
 *     phil_curated_lists:
 *         resource: '@PhilCuratedListsBundle/config/routes.php'
 *         prefix: /lists
 */
return static function (RoutingConfigurator $routes): void {
    $ulid = '[0-7][0-9A-HJKMNP-TV-Z]{25}';
    // The identifier of an item is the application's own, and may hold a slash.
    $item = ['type' => '[a-z][a-z0-9_-]{0,31}', 'item' => '.+'];

    $routes->add(ListsController::ROUTE, '/')
        ->controller(ListsController::class)
        ->methods(['GET', 'POST']);

    $routes->add(AddToListController::ROUTE, '/add/{type}/{item}')
        ->controller(AddToListController::class)
        ->requirements($item)
        ->methods(['GET', 'POST']);

    $routes->add(ListsOfItemController::ROUTE, '/with/{type}/{item}')
        ->controller(ListsOfItemController::class)
        ->requirements($item)
        ->methods(['GET']);

    $routes->add(ListController::ROUTE, '/{list}')
        ->controller(ListController::class)
        ->requirements(['list' => $ulid])
        ->methods(['GET', 'POST']);

    $routes->add(ExportController::ROUTE, '/{list}/export.{format}')
        ->controller(ExportController::class)
        ->requirements(['list' => $ulid, 'format' => 'md|opml'])
        ->methods(['GET']);

    $routes->add(EntryController::ROUTE, '/{list}/entries/{entry}')
        ->controller(EntryController::class)
        ->requirements(['list' => $ulid, 'entry' => $ulid])
        ->methods(['GET', 'POST']);
};
