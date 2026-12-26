<?php

declare(strict_types=1);

use Phil\UserListsBundle\Infrastructure\Http\AddToListsController;
use Phil\UserListsBundle\Infrastructure\Http\ExportController;
use Phil\UserListsBundle\Infrastructure\Http\ListController;
use Phil\UserListsBundle\Infrastructure\Http\ListFeedController;
use Phil\UserListsBundle\Infrastructure\Http\ListsController;
use Symfony\Component\Routing\Loader\Configurator\RoutingConfigurator;

/*
 * The pages of the lists, imported by the application under the prefix of its choice. The page of a list and its feed
 * answer visitors too, for the lists their owner shares: leave them open in the firewall, the pages check the rest.
 *
 *     phil_user_lists:
 *         resource: '@PhilUserListsBundle/config/routes.php'
 *         prefix: /lists
 */
return static function (RoutingConfigurator $routes): void {
    $list = '[0-7][0-9A-HJKMNP-TV-Z]{25}';

    $routes->add(ListsController::ROUTE, '/')
        ->controller(ListsController::class)
        ->methods(['GET', 'POST']);

    $routes->add(ExportController::ROUTE_ALL, '/export.json')
        ->controller([ExportController::class, 'all'])
        ->methods(['GET']);

    // The identifier of a member is the application's own, and may hold a slash.
    $routes->add(AddToListsController::ROUTE, '/add/{member}')
        ->controller(AddToListsController::class)
        ->requirements(['member' => '.+'])
        ->methods(['GET', 'POST']);

    $routes->add(ListController::ROUTE, '/{list}')
        ->controller(ListController::class)
        ->requirements(['list' => $list])
        ->methods(['GET', 'POST']);

    $routes->add(ListFeedController::ROUTE, '/{list}/feed')
        ->controller(ListFeedController::class)
        ->requirements(['list' => $list])
        ->methods(['GET']);

    $routes->add(ExportController::ROUTE_MEMBERS, '/{list}/members.csv')
        ->controller([ExportController::class, 'members'])
        ->requirements(['list' => $list])
        ->methods(['GET']);
};
