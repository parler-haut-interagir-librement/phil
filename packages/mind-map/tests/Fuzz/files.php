<?php

declare(strict_types=1);

/*
 * Any bytes read as each format the library reads: refused with InvalidMindMap, or read into a map whose writing
 * reads back to the same writing.
 *
 * Run by `phil-dev fuzz`, which sets PHIL_DEV_AUTOLOAD and gives this file the fuzzer's `$config`.
 */
use Phil\MindMap\Exception\InvalidMindMap;
use Phil\MindMap\Format\CanvasExport;
use Phil\MindMap\Format\Freeplane;
use Phil\MindMap\Format\MarkdownOutline;
use Phil\MindMap\Format\MindMapJson;
use Phil\MindMap\Format\Opml;
use Phil\MindMap\Format\UjoOutline;
use Phil\MindMap\Html\OutlineHtml;

$autoload = getenv('PHIL_DEV_AUTOLOAD');

if (!is_string($autoload)) {
    throw new RuntimeException('PHIL_DEV_AUTOLOAD names the autoloader: run this target through phil-dev fuzz.');
}

require $autoload;

/** @var PhpFuzzer\Config $config */
$config->setTarget(static function (string $input): void {
    $formats = [
        'MindMapJson' => [MindMapJson::decode(...), MindMapJson::encode(...)],
        'Opml' => [Opml::decode(...), Opml::encode(...)],
        'Freeplane' => [Freeplane::decode(...), Freeplane::encode(...)],
        'MarkdownOutline' => [MarkdownOutline::decode(...), MarkdownOutline::encode(...)],
    ];

    foreach ($formats as $name => [$decode, $encode]) {
        try {
            $map = $decode($input);
        } catch (InvalidMindMap) {
            continue;
        }

        $written = $encode($map);

        if ($encode($decode($written)) !== $written) {
            throw new LogicException($name.': a map does not read back as it was written.');
        }

        MindMapJson::decode(MindMapJson::encode($map));
        UjoOutline::fromDocument(UjoOutline::toDocument($map));
        CanvasExport::toCanvas($map);
        OutlineHtml::render($map);
    }
});
