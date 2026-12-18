<?php

declare(strict_types=1);

use Phil\ModerationBundle\Infrastructure\Http\AdminController;
use Symfony\Component\Routing\Loader\Configurator\RoutingConfigurator;

/*
 * The pages of the moderation, behind the application's firewall: import them under a prefix of the administration.
 */
return static function (RoutingConfigurator $routes): void {
    $routes->add(AdminController::QUEUE_ROUTE, '/')->controller([AdminController::class, 'queue'])->methods(['GET']);
    $routes->add(AdminController::ENTRY_ROUTE, '/entry')->controller([AdminController::class, 'entry'])->methods(['GET']);
    $routes->add(AdminController::DECIDE_ROUTE, '/entry')->controller([AdminController::class, 'decide'])->methods(['POST']);
    $routes->add(AdminController::MEMBER_ROUTE, '/member')->controller([AdminController::class, 'member'])->methods(['GET']);
    $routes->add(AdminController::NOTE_ROUTE, '/member/notes')->controller([AdminController::class, 'note'])->methods(['POST']);
    $routes->add(AdminController::NOTE_REMOVE_ROUTE, '/member/notes/{id}/remove')
        ->controller([AdminController::class, 'removeNote'])
        ->requirements(['id' => AdminController::ID])
        ->methods(['POST']);
    $routes->add(AdminController::DEFER_ROUTE, '/entry/defer')->controller([AdminController::class, 'defer'])->methods(['POST']);
    $routes->add(AdminController::RESUME_ROUTE, '/entry/resume')->controller([AdminController::class, 'resume'])->methods(['POST']);
    $routes->add(AdminController::APPEALS_ROUTE, '/appeals')->controller([AdminController::class, 'appeals'])->methods(['GET']);
    $routes->add(AdminController::APPEAL_ROUTE, '/appeals/{id}')
        ->controller([AdminController::class, 'appeal'])
        ->requirements(['id' => AdminController::ID])
        ->methods(['GET']);
    $routes->add(AdminController::RESOLVE_ROUTE, '/appeals/{id}')
        ->controller([AdminController::class, 'resolveAppeal'])
        ->requirements(['id' => AdminController::ID])
        ->methods(['POST']);
};
