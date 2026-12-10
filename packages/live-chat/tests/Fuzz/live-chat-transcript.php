<?php

declare(strict_types=1);

/*
 * The plain-text transcript on any message a visitor or an agent could write: the text is valid UTF-8, holds no control
 * character but line breaks, and every line of a message is indented, so that a message never starts a line of its own
 * that would read as the heading of another.
 *
 * Run by `phil-dev fuzz`, which sets PHIL_DEV_AUTOLOAD and gives this file the fuzzer's `$config`.
 */

use Phil\LiveChat\PlainTextTranscript;
use Phil\LiveChat\Speaker;
use Phil\LiveChat\Transcript;
use Phil\LiveChat\TranscriptLine;

$autoload = getenv('PHIL_DEV_AUTOLOAD');

if (!is_string($autoload)) {
    throw new RuntimeException('PHIL_DEV_AUTOLOAD names the autoloader: run this target through phil-dev fuzz.');
}

require $autoload;

/** @var PhpFuzzer\Config $config */
$config->setTarget(static function (string $input): void {
    $at = new DateTimeImmutable('2026-12-05 10:00:00 UTC');
    $text = new PlainTextTranscript()->render(new Transcript('chat', $at, [
        new TranscriptLine(Speaker::Visitor, $at, $input),
        new TranscriptLine(Speaker::Staff, $at, $input),
    ]));

    if (!mb_check_encoding($text, 'UTF-8') || 1 === preg_match('/[^\P{C}\n]|[\x{2028}\x{2029}]/u', $text)) {
        throw new LogicException('A transcript holds a control character.');
    }

    foreach (explode("\n", $text) as $line) {
        if ('' === $line || str_starts_with($line, '    ') || 1 === preg_match('/^\[2026-12-05 10:00\] (Visitor|Staff):$/D', $line)) {
            continue;
        }

        throw new LogicException('A message line of a transcript is not indented.');
    }
});
