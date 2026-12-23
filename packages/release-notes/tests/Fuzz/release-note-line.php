<?php

declare(strict_types=1);

/*
 * The note reader on any line a migration's message could hold: a line is no note, a note, or refused with
 * InvalidReleaseNote, nothing else; a note read keeps its bounds — 1 to 1 000 characters, no control character
 * nor one that turns the direction of the text, nothing to trim — and reads back the same from its own line.
 *
 * Run by `phil-dev fuzz`, which sets PHIL_DEV_AUTOLOAD and gives this file the fuzzer's `$config`.
 */

use Phil\ReleaseNotes\Exception\InvalidReleaseNote;
use Phil\ReleaseNotes\NoteLine;

$autoload = getenv('PHIL_DEV_AUTOLOAD');

if (!is_string($autoload)) {
    throw new RuntimeException('PHIL_DEV_AUTOLOAD names the autoloader: run this target through phil-dev fuzz.');
}

require $autoload;

/** @var PhpFuzzer\Config $config */
$config->setTarget(static function (string $input): void {
    try {
        $note = NoteLine::parse($input);
    } catch (InvalidReleaseNote) {
        return;
    }

    if (!$note instanceof NoteLine) {
        return;
    }

    $length = mb_strlen($note->text, 'UTF-8');

    if ($length < 1 || $length > NoteLine::MAX_TEXT_LENGTH || 1 !== preg_match('/^[^\p{Cc}\x{202A}-\x{202E}\x{2066}-\x{2069}]+$/uD', $note->text)) {
        throw new LogicException('A note read holds a text out of its bounds.');
    }

    if (trim($note->text) !== $note->text) {
        throw new LogicException('A note read keeps white space around its text.');
    }

    if (NoteLine::parse($note->toLine())?->toLine() !== $note->toLine()) {
        throw new LogicException('A note does not read back the same from its own line.');
    }
});
