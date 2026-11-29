<?php

declare(strict_types=1);

/*
 * The reading of stored unlocks nobody wrote, from a damaged or tampered column. Any input gives unlocks within the
 * limit of milestones, or the library's own exception; what they store reads back to the same unlocks, and a goal
 * built from their identifiers reports progress on them.
 *
 * Run by `phil-dev fuzz`, which sets PHIL_DEV_AUTOLOAD and gives this file the fuzzer's `$config`.
 */

use Phil\Milestones\CounterKind;
use Phil\Milestones\Exception\InvalidUnlock;
use Phil\Milestones\Goal;
use Phil\Milestones\Milestone;
use Phil\Milestones\Unlocks;

$autoload = getenv('PHIL_DEV_AUTOLOAD');

if (!is_string($autoload)) {
    throw new RuntimeException('PHIL_DEV_AUTOLOAD names the autoloader: run this target through phil-dev fuzz.');
}

require $autoload;

/** @var PhpFuzzer\Config $config */
$config->setTarget(static function (string $input): void {
    try {
        $unlocks = Unlocks::fromString($input);
    } catch (InvalidUnlock) {
        return;
    }

    if (count($unlocks) > Goal::MAX_MILESTONES) {
        throw new LogicException('Stored unlocks hold at most the limit of milestones.');
    }

    $stored = $unlocks->toString();
    $read = Unlocks::fromString($stored);

    if ($read->ids() !== $unlocks->ids() || $read->toString() !== $stored || $read->isClosed() !== $unlocks->isClosed()) {
        throw new LogicException('Stored unlocks do not read back to the same unlocks.');
    }

    if (0 === count($unlocks)) {
        return;
    }

    $milestones = [];

    foreach ($unlocks->ids() as $i => $id) {
        $milestones[] = new Milestone($id, $i + 1);
    }

    $progress = new Goal('fuzzed', CounterKind::Entered, $milestones)->progress(0, $unlocks);

    if (!$progress->isComplete()) {
        throw new LogicException('A goal of the unlocked milestones is complete.');
    }
});
$config->setMaxLen(Unlocks::MAX_STORED_LENGTH + 16);
