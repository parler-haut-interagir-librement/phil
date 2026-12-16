<?php

declare(strict_types=1);

/*
 * The reader of IP lists on any bytes: a list is read or refused with InvalidList, nothing else; every address written
 * alone on a line of a list that reads is found in it, and the merged ranges are never more than the lines.
 *
 * Run by `phil-dev fuzz`, which sets PHIL_DEV_AUTOLOAD and gives this file the fuzzer's `$config`.
 */

use Phil\FraudSignals\Exception\InvalidList;
use Phil\FraudSignals\IpRangeList;

$autoload = getenv('PHIL_DEV_AUTOLOAD');

if (!is_string($autoload)) {
    throw new RuntimeException('PHIL_DEV_AUTOLOAD names the autoloader: run this target through phil-dev fuzz.');
}

require $autoload;

/** @var PhpFuzzer\Config $config */
$config->setTarget(static function (string $input): void {
    try {
        $list = IpRangeList::fromText($input);
    } catch (InvalidList $invalidList) {
        if ($invalidList->listLine < 0 || $invalidList->listLine > substr_count($input, "\n") + 1) {
            throw new LogicException('A refused list names a line it does not hold.', $invalidList->getCode(), $invalidList);
        }

        return;
    }

    if ($list->count() > substr_count($input, "\n") + 1) {
        throw new LogicException('A list holds more ranges than lines.');
    }

    foreach (explode("\n", $input) as $line) {
        $address = trim($line);

        if (false !== filter_var($address, \FILTER_VALIDATE_IP) && !$list->contains($address)) {
            throw new LogicException('An address of the list is not found in it.');
        }
    }
});
