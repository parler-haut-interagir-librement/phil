<?php

declare(strict_types=1);

use Phil\GuardianConsentBundle\Infrastructure\Http\ConfirmationController;
use Phil\GuardianConsentBundle\Infrastructure\Http\MemberController;
use Symfony\Component\Routing\Loader\Configurator\RoutingConfigurator;

/*
 * The pages of the consents, under the prefix the application gives them:
 *
 *     phil_guardian_consent:
 *         resource: '@PhilGuardianConsentBundle/config/routes.php'
 *         prefix: /guardian-consent
 *
 * The member's pages, `/request` and `/handover`, sit behind the application's firewall; the guardian's page,
 * `/confirm/{token}`, is reached without an account, the token being the only key. It takes only the form of a
 * token: 22 characters, a dot, 43 characters of base64url.
 */
return static function (RoutingConfigurator $routes): void {
    $token = ['token' => '[A-Za-z0-9_-]{22}\.[A-Za-z0-9_-]{43}'];

    $routes->add(MemberController::REQUEST_FORM, '/request')->controller([MemberController::class, 'requestForm'])->methods(['GET']);
    $routes->add(MemberController::REQUEST, '/request')->controller([MemberController::class, 'request'])->methods(['POST']);
    $routes->add(MemberController::HANDOVER_FORM, '/handover')->controller([MemberController::class, 'handoverForm'])->methods(['GET']);
    $routes->add(MemberController::HANDOVER, '/handover')->controller([MemberController::class, 'handOver'])->methods(['POST']);
    $routes->add(ConfirmationController::OPEN, '/confirm/{token}')->controller([ConfirmationController::class, 'open'])->methods(['GET'])->requirements($token);
    $routes->add(ConfirmationController::DECIDE, '/confirm/{token}')->controller([ConfirmationController::class, 'decide'])->methods(['POST'])->requirements($token);
};
