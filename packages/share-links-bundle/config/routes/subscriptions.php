<?php

declare(strict_types=1);

use Phil\ShareLinksBundle\Infrastructure\Http\LinkAddress;
use Phil\ShareLinksBundle\Infrastructure\Http\SubscriptionController;
use Symfony\Component\Routing\Loader\Configurator\RoutingConfigurator;

/*
 * The pages of a reader's subscription, under the prefix of the pages a link opens, with `subscriptions` enabled:
 *
 *     phil_share_links_subscriptions:
 *         resource: '@PhilShareLinksBundle/config/routes/subscriptions.php'
 *         prefix: /s
 */
return static function (RoutingConfigurator $routes): void {
    $token = ['token' => '[A-Za-z0-9_-]{43}'];

    $routes->add(SubscriptionController::SUBSCRIBE, '/{address}/subscribe')->controller([SubscriptionController::class, 'subscribe'])->methods(['GET', 'POST'])->requirements(['address' => LinkAddress::REQUIREMENT]);
    $routes->add(SubscriptionController::CONFIRM, '/subscription/{token}')->controller([SubscriptionController::class, 'confirm'])->methods(['GET', 'POST'])->requirements($token);
    $routes->add(SubscriptionController::STOP, '/subscription/{token}/stop')->controller([SubscriptionController::class, 'stop'])->methods(['GET', 'POST'])->requirements($token);
};
