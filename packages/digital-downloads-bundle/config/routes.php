<?php

declare(strict_types=1);

use Phil\DigitalDownloadsBundle\Infrastructure\Http\FileController;
use Phil\DigitalDownloadsBundle\Infrastructure\Http\GiveawayController;
use Phil\DigitalDownloadsBundle\Infrastructure\Http\PageController;
use Symfony\Component\Routing\Loader\Configurator\RoutingConfigurator;

/*
 * The pages of the downloads, under the prefix the application gives them:
 *
 *     phil_digital_downloads:
 *         resource: '@PhilDigitalDownloadsBundle/config/routes.php'
 *         prefix: /downloads
 *
 * A secret is 256 bits in base64url, 43 characters. GET pages change nothing; every change is a POST with the CSRF
 * token.
 */
return static function (RoutingConfigurator $routes): void {
    $secret = ['secret' => '[A-Za-z0-9_-]{43}'];

    $routes->add(PageController::SHOW, '/page/{secret}')->controller([PageController::class, 'show'])->methods(['GET', 'HEAD'])->requirements($secret);
    $routes->add(PageController::RESEND, '/page')->controller([PageController::class, 'resend'])->methods(['GET', 'HEAD', 'POST']);
    $routes->add(FileController::DOWNLOAD, '/file')->controller(FileController::class)->methods(['GET', 'HEAD']);
    $routes->add(GiveawayController::REQUEST, '/free/{product}')->controller([GiveawayController::class, 'request'])->methods(['GET', 'HEAD', 'POST'])->requirements(['product' => '[A-Za-z0-9][A-Za-z0-9_.:-]{0,127}']);
    $routes->add(GiveawayController::CONFIRM, '/confirm/{secret}')->controller([GiveawayController::class, 'confirm'])->methods(['GET', 'HEAD', 'POST'])->requirements($secret);
};
