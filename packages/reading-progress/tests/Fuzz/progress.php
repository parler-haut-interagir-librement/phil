<?php

declare(strict_types=1);

/*
 * The reading of stored progress nobody wrote, from a damaged or tampered column. Any input gives progress within its
 * bounds, or the library's own exception; what it stores reads back to the same progress, and resuming it in a small
 * document gives a position that document holds, or a lost one.
 *
 * Run by `phil-dev fuzz`, which sets PHIL_DEV_AUTOLOAD and gives this file the fuzzer's `$config`.
 */

use Phil\ReadingProgress\Block;
use Phil\ReadingProgress\Document;
use Phil\ReadingProgress\Exception\InvalidProgress;
use Phil\ReadingProgress\Position;
use Phil\ReadingProgress\Progress;

$autoload = getenv('PHIL_DEV_AUTOLOAD');

if (!is_string($autoload)) {
    throw new RuntimeException('PHIL_DEV_AUTOLOAD names the autoloader: run this target through phil-dev fuzz.');
}

require $autoload;

$document = new Document('fuzzed', [new Block('a', 'Où / « là » 12'), new Block('p:1', 'Hello world'), new Block('c')]);

/** @var PhpFuzzer\Config $config */
$config->setTarget(static function (string $input) use ($document): void {
    try {
        $progress = Progress::fromString($input);
    } catch (InvalidProgress) {
        return;
    }

    if ($progress->furthestPercent < 0 || $progress->furthestPercent > 100) {
        throw new LogicException('Stored progress holds a percent from 0 to 100.');
    }

    $stored = $progress->toString();

    if (Progress::fromString($stored)->toString() !== $stored || strlen($stored) > Progress::MAX_STORED_LENGTH) {
        throw new LogicException('Stored progress does not read back to the same progress.');
    }

    $location = $progress->resume($document);

    if ($location->position instanceof Position && !$document->has($location->position->blockId)) {
        throw new LogicException('A resumed position names a block of the document.');
    }

    if ($location->position instanceof Position) {
        $percent = $document->percentAt($location->position);

        if ($percent < 0 || $percent > 100) {
            throw new LogicException('A percent is from 0 to 100.');
        }
    }
});
$config->setMaxLen(Progress::MAX_STORED_LENGTH + 16);
