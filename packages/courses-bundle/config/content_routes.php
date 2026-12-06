<?php

declare(strict_types=1);

use Phil\CoursesBundle\Application\ContentSignatures;
use Phil\CoursesBundle\Infrastructure\Http\ContentController;
use Phil\CoursesBundle\Infrastructure\Http\ScormFrameController;
use Symfony\Component\Routing\Loader\Configurator\RoutingConfigurator;
use Symfony\Component\Routing\Requirement\Requirement;

/*
 * The files of the imported packages, served on the content origin only, outside the application's firewall, under the
 * signed prefix of a launch: a request to another host, or under a prefix forged, altered, expired or signed for
 * another course, is not found.
 *
 *     phil_courses_content:
 *         resource: '@PhilCoursesBundle/config/content_routes.php'
 *         prefix: /
 */
return static function (RoutingConfigurator $routes): void {
    $routes->add(ScormFrameController::ROUTE, '/'.ScormFrameController::PATH.'/{file}')
        ->controller([ScormFrameController::class, 'serve'])
        ->requirements(['file' => 'frame\.html|scorm_frame\.js|lib/cmi\.js|lib/api\.js'])
        ->methods(['GET', 'HEAD']);
    $routes->add(ContentController::ROUTE, '/{prefix}/{path}')
        ->controller([ContentController::class, 'serve'])
        ->requirements(['prefix' => ContentSignatures::PATTERN, 'path' => Requirement::UUID.'/.+'])
        ->methods(['GET', 'HEAD']);
};
