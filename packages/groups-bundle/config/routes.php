<?php

declare(strict_types=1);

use Phil\GroupsBundle\Infrastructure\Http\GroupsController;
use Symfony\Component\Routing\Loader\Configurator\RoutingConfigurator;

/*
 * The pages of the groups, imported by the application where it wants them:
 *
 *     # config/routes/phil_groups.yaml
 *     phil_groups:
 *         resource: '@PhilGroupsBundle/config/routes.php'
 *         prefix: /groups
 *
 * "new" is not a slug a group can take under this prefix: the form that creates one answers there first.
 */
return static function (RoutingConfigurator $routes): void {
    $slug = ['slug' => '[a-z0-9](?:[a-z0-9-]{0,62}[a-z0-9])?'];

    $routes->add(GroupsController::DIRECTORY_ROUTE, '/')
        ->controller([GroupsController::class, 'directory'])
        ->methods(['GET']);
    $routes->add(GroupsController::CREATE_ROUTE, '/new')
        ->controller([GroupsController::class, 'create'])
        ->methods(['GET', 'POST']);
    $routes->add(GroupsController::GROUP_ROUTE, '/{slug}')
        ->controller([GroupsController::class, 'group'])
        ->requirements($slug)
        ->methods(['GET']);
    $routes->add(GroupsController::EDIT_ROUTE, '/{slug}/edit')
        ->controller([GroupsController::class, 'edit'])
        ->requirements($slug)
        ->methods(['GET', 'POST']);
    $routes->add(GroupsController::JOIN_ROUTE, '/{slug}/join')
        ->controller([GroupsController::class, 'join'])
        ->requirements($slug)
        ->methods(['POST']);
    $routes->add(GroupsController::LEAVE_ROUTE, '/{slug}/leave')
        ->controller([GroupsController::class, 'leave'])
        ->requirements($slug)
        ->methods(['POST']);
    $routes->add(GroupsController::APPROVE_ROUTE, '/{slug}/approve')
        ->controller([GroupsController::class, 'approve'])
        ->requirements($slug)
        ->methods(['POST']);
};
