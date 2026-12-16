<?php

declare(strict_types=1);

/*
 * The reader of domain lists on any bytes: a list is read or refused with InvalidList, nothing else; every domain
 * written alone on a line of a list that reads covers an address at it and at a subdomain of it.
 *
 * Run by `phil-dev fuzz`, which sets PHIL_DEV_AUTOLOAD and gives this file the fuzzer's `$config`.
 */

use Phil\FraudSignals\DomainList;
use Phil\FraudSignals\Exception\InvalidList;

$autoload = getenv('PHIL_DEV_AUTOLOAD');

if (!is_string($autoload)) {
    throw new RuntimeException('PHIL_DEV_AUTOLOAD names the autoloader: run this target through phil-dev fuzz.');
}

require $autoload;

/** @var PhpFuzzer\Config $config */
$config->setTarget(static function (string $input): void {
    try {
        $list = DomainList::fromText($input);
    } catch (InvalidList) {
        return;
    }

    foreach (explode("\n", $input) as $line) {
        $domain = trim($line);

        if (1 !== preg_match('/^[a-z0-9-]+(\.[a-z0-9-]+)*$/D', $domain)) {
            continue;
        }

        if (!$list->containsEmail('a@'.$domain) || !$list->containsEmail('a@sub.'.$domain)) {
            throw new LogicException('A domain of the list does not cover its addresses.');
        }
    }
});
