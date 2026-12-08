<?php

declare(strict_types=1);

/*
 * The three-way merge on inputs nobody wrote: the input cut in three, a base and two sides, merged by words and by
 * lines. The chunks must give each of the three texts back, and a side that left the base alone must merge cleanly
 * into the other side.
 *
 * Run by `phil-dev fuzz`, which sets PHIL_DEV_AUTOLOAD and gives this file the fuzzer's `$config`.
 */

use Phil\TextDiff\Exception\TextDiffException;
use Phil\TextDiff\MergeChunk;
use Phil\TextDiff\TextDiff;
use Phil\TextDiff\Tokenizer;

$autoload = getenv('PHIL_DEV_AUTOLOAD');

if (!is_string($autoload)) {
    throw new RuntimeException('PHIL_DEV_AUTOLOAD names the autoloader: run this target through phil-dev fuzz.');
}

require $autoload;

$differ = new TextDiff();

/** @var PhpFuzzer\Config $config */
$config->setTarget(static function (string $input) use ($differ): void {
    $third = intdiv(strlen($input), 3);
    $base = substr($input, 0, $third);
    $ours = substr($input, $third, $third);
    $theirs = substr($input, 2 * $third);

    try {
        foreach ([Tokenizer::Words, Tokenizer::Lines] as $tokenizer) {
            $merge = $differ->merge($base, $ours, $theirs, $tokenizer);

            foreach (['base' => $base, 'ours' => $ours, 'theirs' => $theirs] as $side => $text) {
                if (implode('', array_map(static fn (MergeChunk $chunk): string => $chunk->{$side}, $merge->chunks)) !== $text) {
                    throw new LogicException(sprintf('The %s chunks do not give the %s text back.', $tokenizer->value, $side));
                }
            }

            if ($differ->merge($base, $base, $theirs, $tokenizer)->text() !== $theirs) {
                throw new LogicException(sprintf('A side left alone does not merge into the other (%s).', $tokenizer->value));
            }
        }
    } catch (TextDiffException) {
        // The failure the library promises for a text that is not UTF-8.
    }
});
$config->setMaxLen(4096);
