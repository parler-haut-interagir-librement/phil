<?php

declare(strict_types=1);

/*
 * The ladder reader on any JSON: it reads a ladder or refuses it with InvalidTrustLadder, nothing else; a ladder read
 * holds 1 to 16 levels, at most 64 privileges, each opened at a level it has, and an entry level that asks for nothing.
 *
 * Run by `phil-dev fuzz`, which sets PHIL_DEV_AUTOLOAD and gives this file the fuzzer's `$config`.
 */

use Phil\TrustLevels\Exception\InvalidTrustLadder;
use Phil\TrustLevels\TrustLadder;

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
        $ladder = TrustLadder::fromArray($decoded);
    } catch (InvalidTrustLadder) {
        return;
    }

    $levels = count($ladder->levels);

    if ($levels < 1 || $levels > TrustLadder::MAX_LEVELS || count($ladder->privileges) > TrustLadder::MAX_PRIVILEGES) {
        throw new LogicException('A ladder read breaks its own bounds.');
    }

    if ([] !== $ladder->entry()->requires || $ladder->entry()->manual) {
        throw new LogicException('A ladder read has an entry level that asks for something.');
    }

    foreach ($ladder->privileges as $privilege => $minimum) {
        if (!$ladder->allows($minimum, $privilege)) {
            throw new LogicException('A ladder read opens a privilege at no level.');
        }
    }
});
