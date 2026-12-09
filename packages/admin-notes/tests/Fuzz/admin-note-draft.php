<?php

declare(strict_types=1);

/*
 * The draft reader on any JSON: a draft is read or refused with InvalidNote, nothing else; a draft read keeps its
 * bounds — a body of 1 to 5 000 characters, no control character but a line break, no carriage return, nothing to
 * trim — and reads back the same through toArray().
 *
 * Run by `phil-dev fuzz`, which sets PHIL_DEV_AUTOLOAD and gives this file the fuzzer's `$config`.
 */

use Phil\AdminNotes\Exception\InvalidNote;
use Phil\AdminNotes\NoteDraft;

$autoload = getenv('PHIL_DEV_AUTOLOAD');

if (!is_string($autoload)) {
    throw new RuntimeException('PHIL_DEV_AUTOLOAD names the autoloader: run this target through phil-dev fuzz.');
}

require $autoload;

/** @var PhpFuzzer\Config $config */
$config->setTarget(static function (string $input): void {
    try {
        $decoded = json_decode($input, true, 16, \JSON_THROW_ON_ERROR);
    } catch (JsonException) {
        return;
    }

    if (!is_array($decoded)) {
        return;
    }

    try {
        $draft = NoteDraft::fromArray($decoded);
    } catch (InvalidNote) {
        return;
    }

    $length = mb_strlen($draft->body, 'UTF-8');

    if ($length < 1 || $length > NoteDraft::MAX_BODY_LENGTH || 1 === preg_match('/[^\P{C}\n]/u', $draft->body) || str_contains($draft->body, "\r")) {
        throw new LogicException('A draft read holds a body out of its bounds.');
    }

    if (trim($draft->body) !== $draft->body) {
        throw new LogicException('A draft read keeps white space around its body.');
    }

    if (NoteDraft::fromArray($draft->toArray())->toArray() !== $draft->toArray()) {
        throw new LogicException('A draft does not read back the same.');
    }
});
