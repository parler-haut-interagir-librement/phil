<?php

declare(strict_types=1);

/*
 * The reader of Markdown sections on any bytes, the first line being the heading asked for: a section is found or
 * refused with UnknownSection, nothing else; replacing it keeps everything before its heading, and the heading itself.
 *
 * Run by `phil-dev fuzz`, which sets PHIL_DEV_AUTOLOAD and gives this file the fuzzer's `$config`.
 */

use Phil\ContentTemplates\Exception\UnknownSection;
use Phil\ContentTemplates\MarkdownSections;

$autoload = getenv('PHIL_DEV_AUTOLOAD');

if (!is_string($autoload)) {
    throw new RuntimeException('PHIL_DEV_AUTOLOAD names the autoloader: run this target through phil-dev fuzz.');
}

require $autoload;

$sections = new MarkdownSections();

/** @var PhpFuzzer\Config $config */
$config->setTarget(static function (string $input) use ($sections): void {
    [$heading, $document] = array_pad(explode("\n", $input, 2), 2, '');

    try {
        $preview = $sections->preview($document, $heading);
    } catch (UnknownSection) {
        return;
    }

    if ($preview->level < 1 || $preview->level > 6) {
        throw new LogicException('A section has a level out of 1 to 6.');
    }

    $replaced = $sections->replace($document, $heading, 'REPLACED');

    if (!str_contains($replaced, 'REPLACED') || $sections->preview($replaced, $heading)->level !== $preview->level) {
        throw new LogicException('A replaced section lost its heading or its content.');
    }
});
