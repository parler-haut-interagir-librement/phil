<?php

declare(strict_types=1);

/*
 * The state reader on any bytes: it reads a state or refuses it with InvalidSpaceState, nothing else; a state read
 * stays within its bounds and is written back to a document that reads to the same state.
 *
 * Run by `phil-dev fuzz`, which sets PHIL_DEV_AUTOLOAD and gives this file the fuzzer's `$config`.
 */

use Phil\Spaces\Exception\InvalidSpaceState;
use Phil\Spaces\ModuleRegistry;
use Phil\Spaces\Spaces;
use Phil\Spaces\SpaceStateCodec;

$autoload = getenv('PHIL_DEV_AUTOLOAD');

if (!is_string($autoload)) {
    throw new RuntimeException('PHIL_DEV_AUTOLOAD names the autoloader: run this target through phil-dev fuzz.');
}

require $autoload;

/** @var PhpFuzzer\Config $config */
$config->setTarget(static function (string $input): void {
    try {
        $state = SpaceStateCodec::decode($input);
    } catch (InvalidSpaceState) {
        return;
    }

    if (count($state->modules) > ModuleRegistry::MAX_MODULES || count($state->tabOrder) > ModuleRegistry::MAX_MODULES || count($state->roles) > Spaces::MAX_ROLE_CHOICES || $state->version < 0) {
        throw new LogicException('A state read breaks its own bounds.');
    }

    if (SpaceStateCodec::decode(SpaceStateCodec::encode($state)) !== $state) {
        throw new LogicException('A state read does not survive being written back.');
    }
});
