<?php

declare(strict_types=1);

/*
 * Any text read in French and in English, leaning to the future and to the past: refused with UnreadableDate, or read
 * into a period that ends after it starts and says its question, whose confirmation is stored and read back the same.
 *
 * Run by `phil-dev fuzz`, which sets PHIL_DEV_AUTOLOAD and gives this file the fuzzer's `$config`.
 */
use Phil\NaturalDates\ConfirmedDate;
use Phil\NaturalDates\DateReader;
use Phil\NaturalDates\Exception\UnreadableDate;
use Phil\NaturalDates\Preference;
use Phil\NaturalDates\ReadingContext;

$autoload = getenv('PHIL_DEV_AUTOLOAD');

if (!is_string($autoload)) {
    throw new RuntimeException('PHIL_DEV_AUTOLOAD names the autoloader: run this target through phil-dev fuzz.');
}

require $autoload;

$reader = new DateReader();
$timezone = new DateTimeZone('America/Toronto');
$reference = new DateTimeImmutable('2026-11-12 15:30', $timezone);

/** @var PhpFuzzer\Config $config */
$config->setTarget(static function (string $input) use ($reader, $timezone, $reference): void {
    foreach (['fr-CA', 'en-CA'] as $language) {
        foreach (Preference::cases() as $preference) {
            try {
                $reading = $reader->read($input, new ReadingContext($reference, $timezone, $language, $preference));
            } catch (UnreadableDate) {
                continue;
            }

            if ($reading->end <= $reading->start || '' === $reading->question()) {
                throw new LogicException('A reading does not end after it starts, or says no question.');
            }

            $confirmed = $reading->confirm($reading->fingerprint());

            if (ConfirmedDate::fromArray($confirmed->toArray())->toArray() !== $confirmed->toArray()) {
                throw new LogicException('A confirmed date does not read back as it was stored.');
            }
        }
    }
});
