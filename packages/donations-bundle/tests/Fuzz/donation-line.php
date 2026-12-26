<?php

declare(strict_types=1);

/*
 * Any string as the sellable identifier of a gift's line, as a cart sends it: refused with null, or read into a line
 * that writes the same identifier back.
 *
 * Run by `phil-dev fuzz`, which sets PHIL_DEV_AUTOLOAD and gives this file the fuzzer's `$config`.
 */
use Phil\DonationsBundle\Domain\Donation\DonationLine;

$autoload = getenv('PHIL_DEV_AUTOLOAD');

if (!is_string($autoload)) {
    throw new RuntimeException('PHIL_DEV_AUTOLOAD names the autoloader: run this target through phil-dev fuzz.');
}

require $autoload;

/** @var PhpFuzzer\Config $config */
$config->setTarget(static function (string $input): void {
    $line = DonationLine::parse($input);

    if ($line instanceof DonationLine && $line->id() !== $input) {
        throw new LogicException('A line does not write back the identifier it was read from.');
    }
});
