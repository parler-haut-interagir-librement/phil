<?php

declare(strict_types=1);

/*
 * Any bytes typed as a distance: refused, or read back as the same decimal, without leading zeros, of one place.
 *
 * Run by `phil-dev fuzz`, which sets PHIL_DEV_AUTOLOAD and gives this file the fuzzer's `$config`.
 */
use Phil\ExpensesBundle\Domain\Exception\ExpenseRefused;
use Phil\ExpensesBundle\Domain\Policy\Distance;

$autoload = getenv('PHIL_DEV_AUTOLOAD');

if (!is_string($autoload)) {
    throw new RuntimeException('PHIL_DEV_AUTOLOAD names the autoloader: run this target through phil-dev fuzz.');
}

require $autoload;

/** @var PhpFuzzer\Config $config */
$config->setTarget(static function (string $input): void {
    try {
        $distance = Distance::read($input);
    } catch (ExpenseRefused) {
        return;
    }

    $written = $distance->toDecimal();

    if ($distance->tenths < 1 || $distance->tenths > Distance::MAXIMUM_TENTHS || Distance::read($written)->tenths !== $distance->tenths || (float) $written !== (float) $input) {
        throw new LogicException(sprintf('The distance "%s" reads back as "%s".', $input, $written));
    }
});
