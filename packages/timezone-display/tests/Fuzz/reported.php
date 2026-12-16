<?php

declare(strict_types=1);

/*
 * Any bytes read as the time zone a browser reports: refused, or a zone of the tz database under the very name sent,
 * that a formatter writes without another error.
 *
 * Run by `phil-dev fuzz`, which sets PHIL_DEV_AUTOLOAD and gives this file the fuzzer's `$config`.
 */
use Phil\TimezoneDisplay\Exception\InvalidTimeZone;
use Phil\TimezoneDisplay\LocalTimeFormatter;
use Phil\TimezoneDisplay\ReportedTimeZone;
use Phil\TimezoneDisplay\TimeZoneOffer;

$autoload = getenv('PHIL_DEV_AUTOLOAD');

if (!is_string($autoload)) {
    throw new RuntimeException('PHIL_DEV_AUTOLOAD names the autoloader: run this target through phil-dev fuzz.');
}

require $autoload;

$offer = new TimeZoneOffer();
$formatter = new LocalTimeFormatter();
$instant = new DateTimeImmutable('2026-12-12T00:00:00Z');

/** @var PhpFuzzer\Config $config */
$config->setTarget(static function (string $input) use ($offer, $formatter, $instant): void {
    $zone = ReportedTimeZone::parse($input);

    try {
        $accepted = $offer->accept($input);
    } catch (InvalidTimeZone) {
        if ($zone instanceof DateTimeZone) {
            throw new LogicException('A zone read from a browser was refused when accepted.');
        }

        return;
    }

    if (!$zone instanceof DateTimeZone || $zone->getName() !== $input || $accepted->getName() !== $input) {
        throw new LogicException('A zone was accepted under another name than the one sent.');
    }
    $formatter->format($instant, $zone, 'en_CA');
});
