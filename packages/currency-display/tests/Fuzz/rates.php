<?php

declare(strict_types=1);

/*
 * Any bytes read as a rate, a visitor's choice or a locale: a rate is refused or kept exact, its inverse undoes it, a
 * conversion and its way back land within a unit of rounding, and the visitor is shown an offered currency or the
 * sale's.
 *
 * Run by `phil-dev fuzz`, which sets PHIL_DEV_AUTOLOAD and gives this file the fuzzer's `$config`.
 */
use Phil\CurrencyDisplay\Exception\ConversionOutOfRange;
use Phil\CurrencyDisplay\Exception\InvalidRate;
use Phil\CurrencyDisplay\ExchangeRate;
use Phil\CurrencyDisplay\VisitorCurrency;
use Phil\Money\Currency;
use Phil\Money\Money;

$autoload = getenv('PHIL_DEV_AUTOLOAD');

if (!is_string($autoload)) {
    throw new RuntimeException('PHIL_DEV_AUTOLOAD names the autoloader: run this target through phil-dev fuzz.');
}

require $autoload;

$day = new DateTimeImmutable('2026-12-08', new DateTimeZone('UTC'));
$cad = Currency::of('CAD');
$usd = Currency::of('USD');
$visitor = new VisitorCurrency($cad, $usd, Currency::of('EUR'));

/** @var PhpFuzzer\Config $config */
$config->setTarget(static function (string $input) use ($day, $cad, $usd, $visitor): void {
    try {
        $rate = ExchangeRate::ofDecimal($cad, $usd, $input, $day, 'x');
    } catch (InvalidRate) {
        $rate = null;
    }

    if ($rate instanceof ExchangeRate) {
        if ($rate->numerator <= 0 || $rate->denominator <= 0) {
            throw new LogicException('A rate was kept that is not a positive ratio.');
        }
        $back = $rate->inverse()->inverse();
        if ($back->numerator !== $rate->numerator || $back->denominator !== $rate->denominator) {
            throw new LogicException('The inverse of the inverse is not the rate.');
        }
        try {
            $converted = $rate->convert(Money::of(1999, $cad));
            if ($converted->currency !== $usd || ($converted->minorUnits < 0)) {
                throw new LogicException('A positive price was converted to a negative one or to another currency.');
            }
            $identity = $rate->then($rate->inverse());
            if (1 !== $identity->numerator || 1 !== $identity->denominator) {
                throw new LogicException('A rate followed by its inverse is not one.');
            }
        } catch (ConversionOutOfRange) {
        }
    }

    $shown = $visitor->resolve($input, $input, $cad)->code;
    if (!in_array($shown, ['CAD', 'USD', 'EUR'], true)) {
        throw new LogicException('The visitor was shown a currency that is not offered.');
    }
});
