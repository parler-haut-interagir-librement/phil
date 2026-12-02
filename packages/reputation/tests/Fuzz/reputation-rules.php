<?php

declare(strict_types=1);

/*
 * The rules reader on any JSON: it reads rules or refuses them with InvalidReputationRules, nothing else; rules read
 * name 1 to 32 kinds, each earning 1 to 1000 points, a floor no higher than the starting points, and a cap and a
 * threshold within their bounds.
 *
 * Run by `phil-dev fuzz`, which sets PHIL_DEV_AUTOLOAD and gives this file the fuzzer's `$config`.
 */

use Phil\Reputation\Exception\InvalidReputationRules;
use Phil\Reputation\RecognitionKind;
use Phil\Reputation\ReputationRules;

$autoload = getenv('PHIL_DEV_AUTOLOAD');

if (!is_string($autoload)) {
    throw new RuntimeException('PHIL_DEV_AUTOLOAD names the autoloader: run this target through phil-dev fuzz.');
}

require $autoload;

/** @var PhpFuzzer\Config $config */
$config->setTarget(static function (string $input): void {
    try {
        $decoded = json_decode($input, true, 16, \JSON_THROW_ON_ERROR);
    } catch (JsonException) {
        return;
    }

    if (!is_array($decoded)) {
        return;
    }

    try {
        $rules = ReputationRules::fromArray($decoded);
    } catch (InvalidReputationRules) {
        return;
    }

    $kinds = count($rules->kinds);

    if ($kinds < 1 || $kinds > ReputationRules::MAX_KINDS) {
        throw new LogicException('Rules read break the bound on their kinds.');
    }

    foreach ($rules->kinds as $name => $kind) {
        if ($name !== $kind->name || $kind->points < 1 || $kind->points > RecognitionKind::MAX_POINTS) {
            throw new LogicException('Rules read hold a kind out of its bounds.');
        }
    }

    if ($rules->floor < 0 || $rules->floor > $rules->startingPoints || $rules->dailyCap < 1 || $rules->dailyCap > ReputationRules::MAX_DAILY_CAP
        || $rules->serialThreshold < ReputationRules::MIN_SERIAL_THRESHOLD || $rules->serialThreshold > ReputationRules::MAX_SERIAL_THRESHOLD) {
        throw new LogicException('Rules read break their own bounds.');
    }
});
