<?php

declare(strict_types=1);

/*
 * The reading of a stored press kit, on JSON nobody wrote: it never fails but with InvalidPressKit, and a kit it reads
 * is written back as the same array, which reads back as the same kit.
 *
 * Run by `phil-dev fuzz`, which sets PHIL_DEV_AUTOLOAD and gives this file the fuzzer's `$config`.
 */

use Phil\PressKitBundle\Domain\Exception\InvalidPressKit;
use Phil\PressKitBundle\Domain\PressKit;

$autoload = getenv('PHIL_DEV_AUTOLOAD');

if (!is_string($autoload)) {
    throw new RuntimeException('PHIL_DEV_AUTOLOAD names the autoloader: run this target through phil-dev fuzz.');
}

require $autoload;

/** @var PhpFuzzer\Config $config */
$config->setTarget(static function (string $input): void {
    $values = json_decode($input, true, 8);

    if (!is_array($values)) {
        return;
    }

    try {
        $kit = PressKit::fromArray($values);
    } catch (InvalidPressKit) {
        return;
    }

    if (PressKit::fromArray($kit->toArray())->toArray() !== $kit->toArray()) {
        throw new LogicException('A press kit read from JSON is not read back the same.');
    }
});
