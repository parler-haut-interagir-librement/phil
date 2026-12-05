<?php

declare(strict_types=1);

/*
 * The three-way merge of a review on any three texts, read from the input split at its first two NUL bytes: base,
 * proposed and current, each tokenizer in turn. A text that is not UTF-8 is refused by text-diff; otherwise each
 * change that applies points at the very text it removes in the current text, every change applies when the content
 * is the base, and merging them all then gives the proposed text.
 *
 * Run by `phil-dev fuzz`, which sets PHIL_DEV_AUTOLOAD and gives this file the fuzzer's `$config`.
 */

use Phil\SuggestedEdits\Merger;
use Phil\SuggestedEdits\Review;
use Phil\SuggestedEdits\SuggestedChange;
use Phil\SuggestedEdits\Suggestion;
use Phil\SuggestedEdits\Target;
use Phil\TextDiff\Exception\InvalidText;
use Phil\TextDiff\Tokenizer;

$autoload = getenv('PHIL_DEV_AUTOLOAD');

if (!is_string($autoload)) {
    throw new RuntimeException('PHIL_DEV_AUTOLOAD names the autoloader: run this target through phil-dev fuzz.');
}

require $autoload;

$merger = new Merger(64);
$target = Target::of('fuzz:1');
$at = new DateTimeImmutable('2026-12-04 00:00:00');

/** @var PhpFuzzer\Config $config */
$config->setTarget(static function (string $input) use ($merger, $target, $at): void {
    $parts = explode("\x00", $input, 3);
    $base = $parts[0];
    $proposed = $parts[1] ?? $base.'!';
    $current = $parts[2] ?? $base;

    foreach (Tokenizer::cases() as $tokenizer) {
        try {
            $changes = $merger->changes($base, $proposed, $current, $tokenizer);
            $own = $merger->changes($base, $proposed, $base, $tokenizer);
        } catch (InvalidText) {
            // A text that is not UTF-8.
            return;
        }

        foreach ($changes as $index => $change) {
            if ($index !== $change->index) {
                throw new LogicException('A change is out of its place in the list.');
            }

            if ($change->applicable && substr($current, (int) $change->byteStart, (int) $change->byteEnd - (int) $change->byteStart) !== $change->old) {
                throw new LogicException('A change points at another text than the one it removes.');
            }

            if ($change->applicable && mb_substr($current, (int) $change->start, (int) $change->end - (int) $change->start, 'UTF-8') !== $change->old) {
                throw new LogicException('The characters of a change are not its bytes.');
            }
        }

        $suggestion = new Suggestion('01J', $target, 'fuzz', $base, $proposed, $tokenizer, 'Fuzz', $at);
        $applicable = array_map(static fn (SuggestedChange $change): int => $change->index, array_filter($changes, static fn (SuggestedChange $change): bool => $change->applicable));

        if ([] !== $applicable && !mb_check_encoding(new Review($suggestion, $current, $changes)->merged(array_values($applicable)), 'UTF-8')) {
            throw new LogicException('A merge is not UTF-8.');
        }

        if ($base !== $proposed && new Review($suggestion, $base, $own)->merged() !== $proposed) {
            throw new LogicException('Every change on the base does not give the proposed text.');
        }

        if ($base === $proposed && [] !== $own) {
            throw new LogicException('A suggestion that changes nothing has a change.');
        }
    }
});
$config->setMaxLen(2048);
