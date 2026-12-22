<?php

declare(strict_types=1);

use Phil\AccessibilityInfoBundle\Domain\ValueObject\InfoKey;
use Phil\AccessibilityInfoBundle\Infrastructure\Http\OrganizerController;
use Phil\AccessibilityInfoBundle\Infrastructure\Http\PageController;
use Symfony\Component\Routing\Loader\Configurator\RoutingConfigurator;

/*
 * The public page of a venue or an event, and the page of its organisers, in English and in French, imported by the
 * application:
 *
 *     # config/routes/phil_accessibility_info.yaml
 *     phil_accessibility_info:
 *         resource: '@PhilAccessibilityInfoBundle/config/routes.php'
 */
return static function (RoutingConfigurator $routes): void {
    $routes->add(PageController::ROUTE, ['en' => '/accessibility-info/{key}', 'fr' => '/infos-accessibilite/{key}'])
        ->controller(PageController::class)
        ->requirements(['key' => InfoKey::PATTERN])
        ->methods(['GET', 'HEAD']);

    $routes->add(OrganizerController::ROUTE, ['en' => '/accessibility-info/{key}/organizer', 'fr' => '/infos-accessibilite/{key}/organisation'])
        ->controller(OrganizerController::class)
        ->requirements(['key' => InfoKey::PATTERN])
        ->methods(['GET', 'HEAD']);
};
