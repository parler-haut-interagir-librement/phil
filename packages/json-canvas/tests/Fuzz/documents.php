<?php

declare(strict_types=1);

/*
 * Any bytes read as a .canvas file: refused with InvalidCanvas, or read into a canvas whose writing reads back to
 * the same writing, its unknown fields and node types kept.
 *
 * Run by `phil-dev fuzz`, which sets PHIL_DEV_AUTOLOAD and gives this file the fuzzer's `$config`.
 */
use Phil\JsonCanvas\Exception\InvalidCanvas;
use Phil\JsonCanvas\JsonCanvas;
use Phil\JsonCanvas\Node\GroupNode;

$autoload = getenv('PHIL_DEV_AUTOLOAD');

if (!is_string($autoload)) {
    throw new RuntimeException('PHIL_DEV_AUTOLOAD names the autoloader: run this target through phil-dev fuzz.');
}

require $autoload;

/** @var PhpFuzzer\Config $config */
$config->setTarget(static function (string $input): void {
    try {
        $canvas = JsonCanvas::decode($input);
    } catch (InvalidCanvas) {
        return;
    }

    $written = JsonCanvas::encode($canvas);

    if (JsonCanvas::encode(JsonCanvas::decode($written)) !== $written) {
        throw new LogicException('A canvas does not read back as it was written.');
    }

    if (JsonCanvas::encode(JsonCanvas::decode(JsonCanvas::encode($canvas, pretty: false))) !== $written) {
        throw new LogicException('The compact writing of a canvas reads back to another canvas.');
    }

    foreach ($canvas->nodes as $node) {
        $canvas->nodesIn(new GroupNode('fuzz-group', $node->box));
    }
    $canvas->bounds();
});
