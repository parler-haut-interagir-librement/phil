<?php

declare(strict_types=1);

/*
 * The reading of dates nobody wrote: each input gives a date or InvalidDate, never another exception nor a warning.
 * A date read is written back to the same text, its first minute comes before or at its last, and a writer says it
 * in English and in French without failing.
 *
 * Run by `phil-dev fuzz`, which sets PHIL_DEV_AUTOLOAD and gives this file the fuzzer's `$config`.
 */
use Phil\TimelineBundle\Application\DateWriter;
use Phil\TimelineBundle\Domain\Exception\InvalidDate;
use Phil\TimelineBundle\Domain\FuzzyDate;

$autoload = getenv('PHIL_DEV_AUTOLOAD');

if (!is_string($autoload)) {
    throw new RuntimeException('PHIL_DEV_AUTOLOAD names the autoloader: run this target through phil-dev fuzz.');
}

require $autoload;

$writer = new DateWriter();

/** @var PhpFuzzer\Config $config */
$config->setTarget(static function (string $input) use ($writer): void {
    try {
        $date = FuzzyDate::parse($input);
    } catch (InvalidDate) {
        return;
    }

    if ($date->toString() !== $input) {
        throw new LogicException('A date read is not written back to the same text.');
    }

    if ($date->firstMinute() > $date->lastMinute()) {
        throw new LogicException('A date ends before it starts.');
    }

    if ('' === $writer->write($date) || '' === $writer->write($date, 'fr')) {
        throw new LogicException('A date is written as nothing.');
    }
});
