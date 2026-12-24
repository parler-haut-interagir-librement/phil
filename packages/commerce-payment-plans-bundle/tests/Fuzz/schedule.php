<?php

declare(strict_types=1);

/*
 * Any total, count, interval and start, as "minor-units:instalments:interval:unix-time": refused, or split into a
 * schedule that sums to the total, whose instalments differ by one cent at most, the larger first, and fall in order
 * from the start.
 *
 * Run by `phil-dev fuzz`, which sets PHIL_DEV_AUTOLOAD and gives this file the fuzzer's `$config`.
 */
use Phil\CommercePaymentPlansBundle\Domain\Exception\PaymentPlanRefused;
use Phil\CommercePaymentPlansBundle\Domain\PlanTerms;
use Phil\Money\Currency;
use Phil\Money\Money;

$autoload = getenv('PHIL_DEV_AUTOLOAD');

if (!is_string($autoload)) {
    throw new RuntimeException('PHIL_DEV_AUTOLOAD names the autoloader: run this target through phil-dev fuzz.');
}

require $autoload;

/** @var PhpFuzzer\Config $config */
$config->setTarget(static function (string $input): void {
    $parts = explode(':', $input);

    if (4 !== count($parts) || 1 !== preg_match('/^\d{1,12}$/D', $parts[0]) || 1 !== preg_match('/^\d{1,2}$/D', $parts[1]) || 1 !== preg_match('/^\d{1,10}$/D', $parts[3])) {
        return;
    }

    $total = Money::of((int) $parts[0], Currency::of('CAD'));
    $start = new DateTimeImmutable('@'.$parts[3]);

    try {
        $schedule = new PlanTerms('fuzz', (int) $parts[1], $parts[2], Money::zero(Currency::of('CAD')))->schedule($total, $start);
    } catch (PaymentPlanRefused) {
        return;
    }

    $sum = 0;
    $previous = null;

    foreach ($schedule as $index => $instalment) {
        $sum += $instalment->amount->minorUnits;

        if ($index + 1 !== $instalment->position || 0 === $index && $instalment->dueAt !== $start) {
            throw new LogicException('The first instalment is not due at the start, or the positions skip.');
        }

        if (null !== $previous && ($instalment->dueAt <= $previous->dueAt || $previous->amount->minorUnits - $instalment->amount->minorUnits > 1 || $previous->amount->minorUnits < $instalment->amount->minorUnits)) {
            throw new LogicException('The instalments are out of order, or differ by more than a cent.');
        }

        $previous = $instalment;
    }

    if ($sum !== $total->minorUnits) {
        throw new LogicException('The schedule does not sum to the total.');
    }
});
