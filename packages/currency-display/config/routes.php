<?php

declare(strict_types=1);

use Phil\CurrencyDisplay\Http\CurrencyChoiceController;
use Symfony\Component\Routing\Loader\Configurator\RoutingConfigurator;

/*
 * The answer of the currency menu, at the address the application gives it:
 *
 *     phil_currency_display:
 *         resource: '@PhilCurrencyDisplayBundle/config/routes.php'
 *         prefix: /currency
 *         trailing_slash_on_root: false
 *
 * Without the last line, the answer is at /currency/.
 */
return static function (RoutingConfigurator $routes): void {
    $routes->add(CurrencyChoiceController::ROUTE, '')
        ->controller(CurrencyChoiceController::class)
        ->methods(['POST']);
};
