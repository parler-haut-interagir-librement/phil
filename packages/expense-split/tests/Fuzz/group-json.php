<?php

declare(strict_types=1);

/*
 * Any bytes read as a stored group: refused with InvalidGroup, or read into a group whose writing reads back to the
 * same writing, and whose balances add up to zero.
 *
 * Run by `phil-dev fuzz`, which sets PHIL_DEV_AUTOLOAD and gives this file the fuzzer's `$config`.
 */
use Phil\ExpenseSplit\Exception\InvalidGroup;
use Phil\ExpenseSplit\Format\GroupJson;

$autoload = getenv('PHIL_DEV_AUTOLOAD');

if (!is_string($autoload)) {
    throw new RuntimeException('PHIL_DEV_AUTOLOAD names the autoloader: run this target through phil-dev fuzz.');
}

require $autoload;

/** @var PhpFuzzer\Config $config */
$config->setTarget(static function (string $input): void {
    try {
        $group = GroupJson::decode($input);
    } catch (InvalidGroup) {
        return;
    }

    $written = GroupJson::encode($group);

    if (GroupJson::encode(GroupJson::decode($written)) !== $written) {
        throw new LogicException('A group does not read back as it was written.');
    }

    $total = 0;

    foreach ($group->statements() as $statement) {
        $total += $statement->balance()->minorUnits;
    }

    if (0 !== $total) {
        throw new LogicException('The balances of a group do not add up to zero.');
    }
});
