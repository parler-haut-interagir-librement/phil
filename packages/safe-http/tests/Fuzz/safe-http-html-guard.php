<?php

declare(strict_types=1);

/*
 * The guard of the pages of other sites, on pages nobody wrote: the tree of a page it accepts holds in about the
 * memory it was given. The first line of the input is the beginning of the page, the rest is repeated after it, so that what the guard
 * would forget to count shows.
 *
 * Run by `phil-dev fuzz`, which sets PHIL_DEV_AUTOLOAD and gives this file the fuzzer's `$config`.
 */

use Dom\HTMLDocument;
use Phil\SafeHttp\HtmlGuard;

$autoload = getenv('PHIL_DEV_AUTOLOAD');

if (!is_string($autoload)) {
    throw new RuntimeException('PHIL_DEV_AUTOLOAD names the autoloader: run this target through phil-dev fuzz.');
}

require $autoload;

/** @var PhpFuzzer\Config $config */
$config->setTarget(static function (string $input): void {
    [$start, $piece] = explode("\n", $input, 2) + ['', ''];
    $html = $start.str_repeat($piece, 200);

    if (!HtmlGuard::accepts($html, 4 * 1024 * 1024)) {
        return;
    }

    $before = memory_get_usage();
    memory_reset_peak_usage();
    $document = HTMLDocument::createFromString($html, \LIBXML_NOERROR, 'UTF-8');

    // The parser takes a first block of memory whatever the page.
    if (memory_get_peak_usage() - $before > 2 * 4 * 1024 * 1024) {
        throw new LogicException(sprintf('A tree accepted for 4 MiB took %d bytes.', memory_get_peak_usage() - $before));
    }
});
$config->setMaxLen(256);
