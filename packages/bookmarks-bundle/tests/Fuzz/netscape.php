<?php

declare(strict_types=1);

/*
 * The reader of the Netscape bookmark files, on any text: none throws but on a file larger than the bound; each link
 * read has an address, a title on one line and a note without control characters but its line breaks; and a file
 * written from the links read reads back as the same links.
 *
 * The input is the file itself. Run by `phil-dev fuzz`, which sets PHIL_DEV_AUTOLOAD and gives this file the fuzzer's
 * `$config`.
 */

use Phil\BookmarksBundle\Application\Netscape\NetscapeReader;
use Phil\BookmarksBundle\Application\Netscape\NetscapeWriter;

$autoload = getenv('PHIL_DEV_AUTOLOAD');

if (!is_string($autoload)) {
    throw new RuntimeException('PHIL_DEV_AUTOLOAD names the autoloader: run this target through phil-dev fuzz.');
}

require $autoload;

$reader = new NetscapeReader();
$writer = new NetscapeWriter();

/** @var PhpFuzzer\Config $config */
$config->setTarget(static function (string $input) use ($reader, $writer): void {
    $entries = $reader->read($input);

    foreach ($entries as $entry) {
        if ('' === $entry->url || 1 === preg_match('/[\p{C}\n]/u', $entry->title) || 1 === preg_match('/(?!\n)\p{C}/u', $entry->note)) {
            throw new LogicException('A link read holds no address, a title on several lines or a control character.');
        }
    }

    if ($reader->read($writer->write($entries)) !== $entries) {
        throw new LogicException('The links written do not read back as the same links.');
    }
});
