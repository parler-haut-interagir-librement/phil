<?php

declare(strict_types=1);

use Phil\VerificationMarksBundle\Infrastructure\Http\MarksController;
use Phil\VerificationMarksBundle\Infrastructure\Http\VerifierController;
use Symfony\Component\Routing\Loader\Configurator\RoutingConfigurator;

/*
 * The pages of the marks, under the prefix the application gives them:
 *
 *     phil_verification_marks:
 *         resource: '@PhilVerificationMarksBundle/config/routes.php'
 *         prefix: /verification
 *
 * A domain is addressed in its ASCII form, as phil/verification-marks keeps it.
 */
return static function (RoutingConfigurator $routes): void {
    $mark = ['mark' => '[0-7][0-9A-HJKMNP-TV-Z]{25}'];
    $domain = ['domain' => '[a-z0-9.-]{1,253}'];

    $routes->add(MarksController::INDEX, '/')->controller([MarksController::class, 'index'])->methods(['GET']);
    $routes->add(MarksController::LINK, '/link')->controller([MarksController::class, 'link'])->methods(['POST']);
    $routes->add(MarksController::DOMAIN, '/domain')->controller([MarksController::class, 'domain'])->methods(['POST']);
    $routes->add(MarksController::DOMAIN_SHOW, '/domain/{domain}')->controller([MarksController::class, 'showDomain'])->methods(['GET'])->requirements($domain);
    $routes->add(MarksController::DOMAIN_CONFIRM, '/domain/{domain}/confirm')->controller([MarksController::class, 'confirmDomain'])->methods(['POST'])->requirements($domain);
    $routes->add(MarksController::AUTOMATED, '/automated')->controller([MarksController::class, 'automated'])->methods(['POST']);
    $routes->add(MarksController::REVOKE, '/mark/{mark}/revoke')->controller([MarksController::class, 'revoke'])->methods(['POST'])->requirements($mark);
    $routes->add(VerifierController::SHOW, '/verify')->controller([VerifierController::class, 'show'])->methods(['GET']);
    $routes->add(VerifierController::GRANT, '/verify/grant')->controller([VerifierController::class, 'grant'])->methods(['POST']);
    $routes->add(VerifierController::RECOGNIZE, '/verify/recognize')->controller([VerifierController::class, 'recognize'])->methods(['POST']);
    $routes->add(VerifierController::REVOKE, '/verify/revoke')->controller([VerifierController::class, 'revoke'])->methods(['POST']);
};
