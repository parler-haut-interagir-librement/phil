<?php

declare(strict_types=1);

use Phil\AvailabilityBundle\Infrastructure\Http\AbsenceController;
use Phil\AvailabilityBundle\Infrastructure\Http\DatesController;
use Phil\AvailabilityBundle\Infrastructure\Http\HolidaysController;
use Phil\AvailabilityBundle\Infrastructure\Http\ResourceController;
use Symfony\Component\Routing\Loader\Configurator\RoutingConfigurator;
use Symfony\Component\Routing\Requirement\Requirement;

/*
 * The pages of the bundle, imported under a prefix of the application's choice:
 *
 *     phil_availability:
 *         resource: '@PhilAvailabilityBundle/config/routes.php'
 *         prefix: /absences
 *
 * None is public: each asks for a right of `AvailabilityVoter`.
 */
return static function (RoutingConfigurator $routes): void {
    $absence = ['id' => Requirement::UUID];
    $resource = ['resource' => Requirement::UUID];

    $routes->add('phil_availability_absences', '/')
        ->controller([AbsenceController::class, 'index'])
        ->methods(['GET']);
    $routes->add('phil_availability_absence_new', '/new')
        ->controller([AbsenceController::class, 'new'])
        ->methods(['GET', 'POST']);
    $routes->add('phil_availability_absence', '/{id}')
        ->controller([AbsenceController::class, 'show'])
        ->requirements($absence)
        ->methods(['GET']);
    $routes->add('phil_availability_absence_edit', '/{id}/edit')
        ->controller([AbsenceController::class, 'edit'])
        ->requirements($absence)
        ->methods(['GET', 'POST']);
    $routes->add('phil_availability_absence_delete', '/{id}/delete')
        ->controller([AbsenceController::class, 'delete'])
        ->requirements($absence)
        ->methods(['GET', 'POST']);

    $routes->add('phil_availability_dates', '/resources/{resource}/dates')
        ->controller([DatesController::class, 'dates'])
        ->requirements($resource)
        ->methods(['GET', 'POST']);
    $routes->add('phil_availability_date_delete', '/resources/{resource}/dates/{day}/delete')
        ->controller([DatesController::class, 'delete'])
        ->requirements([...$resource, 'day' => Requirement::DATE_YMD])
        ->methods(['POST']);
    $routes->add('phil_availability_resource', '/resources/{resource}')
        ->controller(ResourceController::class)
        ->requirements($resource)
        ->methods(['GET', 'POST']);

    $routes->add('phil_availability_holidays', '/holidays')
        ->controller([HolidaysController::class, 'holidays'])
        ->methods(['GET']);
    $routes->add('phil_availability_holidays_refresh', '/holidays/{feed}/refresh')
        ->controller([HolidaysController::class, 'refresh'])
        ->requirements(['feed' => '[a-z][a-z0-9_-]{0,63}'])
        ->methods(['POST']);
};
