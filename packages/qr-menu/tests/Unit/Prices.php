<?php

declare(strict_types=1);

namespace Phil\QrMenu\Tests\Unit;

use Phil\Money\Currency;
use Phil\Money\Money;

/**
 * Prices in Canadian dollars, or in another currency, for the tests.
 */
trait Prices
{
    private static function cad(int $cents): Money
    {
        return Money::of($cents, Currency::of('CAD'));
    }

    private static function eur(int $cents): Money
    {
        return Money::of($cents, Currency::of('EUR'));
    }
}
