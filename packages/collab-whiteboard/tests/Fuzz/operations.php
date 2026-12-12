<?php

declare(strict_types=1);

/*
 * Any bytes sent as an operation: refused with InvalidWhiteboard, or read into an operation that reads back the same
 * and applies to a board within the limits, or is refused there with InvalidWhiteboard alone.
 *
 * Run by `phil-dev fuzz`, which sets PHIL_DEV_AUTOLOAD and gives this file the fuzzer's `$config`.
 */
use Phil\CollabWhiteboard\Exception\InvalidWhiteboard;
use Phil\CollabWhiteboard\Limits;
use Phil\CollabWhiteboard\Operation\Operations;
use Phil\CollabWhiteboard\WhiteboardFile;

$autoload = getenv('PHIL_DEV_AUTOLOAD');

if (!is_string($autoload)) {
    throw new RuntimeException('PHIL_DEV_AUTOLOAD names the autoloader: run this target through phil-dev fuzz.');
}

require $autoload;

$limits = new Limits(maxElements: 50, maxPoints: 500, maxStrokePoints: 100, maxTextBytes: 1_000, maxCoordinate: 10_000);
$operations = new Operations($limits);
$scene = WhiteboardFile::decode('{"nodes":[{"id":"a","type":"text","text":"A","x":0,"y":0,"width":100,"height":50},{"id":"b","type":"group","x":-200,"y":0,"width":150,"height":150}],"edges":[{"id":"e","fromNode":"a","toNode":"b"}],"collab-whiteboard:strokes":[{"id":"s","kind":"freehand","points":[[0,0],[5,5]],"width":2}]}', $limits);

/** @var PhpFuzzer\Config $config */
$config->setTarget(static function (string $input) use ($operations, $limits, $scene): void {
    try {
        $operation = $operations->decode($input);
    } catch (InvalidWhiteboard) {
        return;
    }

    $sent = json_encode($operation->toArray(), \JSON_THROW_ON_ERROR);

    if (json_encode($operations->fromArray($operation->toArray())->toArray(), \JSON_THROW_ON_ERROR) !== $sent) {
        throw new LogicException('An operation does not read back as it was sent.');
    }

    try {
        $next = $operation->appliedTo($scene);
        $limits->check($next);
    } catch (InvalidWhiteboard) {
        return;
    }

    WhiteboardFile::decode(WhiteboardFile::encode($next), $limits);
});
