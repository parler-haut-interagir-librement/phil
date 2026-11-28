<?php

declare(strict_types=1);

/*
 * The codec on values nobody wrote: whatever it reads, it gives a card or a review log, or refuses with
 * InvalidEncoding, never throws anything else nor warns; a card it gives is then reviewed, previewed and queued
 * without throwing.
 *
 * Run by `phil-dev fuzz`, which sets PHIL_DEV_AUTOLOAD and gives this file the fuzzer's `$config`.
 */

use Phil\SpacedRepetition\Exception\InvalidEncoding;
use Phil\SpacedRepetition\JsonCodec;
use Phil\SpacedRepetition\Rating;
use Phil\SpacedRepetition\ReviewQueue;
use Phil\SpacedRepetition\Scheduler;

$autoload = getenv('PHIL_DEV_AUTOLOAD');

if (!is_string($autoload)) {
    throw new RuntimeException('PHIL_DEV_AUTOLOAD names the autoloader: run this target through phil-dev fuzz.');
}

require $autoload;

$codec = new JsonCodec();
$scheduler = new Scheduler();
$queue = new ReviewQueue($scheduler);
$now = new DateTimeImmutable('2027-03-02T10:00:00Z');

/** @var PhpFuzzer\Config $config */
$config->setTarget(static function (string $input) use ($codec, $scheduler, $queue, $now): void {
    try {
        $card = $codec->decodeCard($input);
    } catch (InvalidEncoding) {
        try {
            $log = $codec->decodeLog($input);
        } catch (InvalidEncoding) {
            return;
        }

        $scheduler->replay($log->cardId, $log->reviewedAt, [$log]);

        return;
    }

    foreach ($scheduler->preview($card, $now) as $outcome) {
        $codec->decodeCard($codec->encodeCard($outcome->card));
        $codec->decodeLog($codec->encodeLog($outcome->log));
    }

    $scheduler->review($card, Rating::Again, $card->due);
    $queue->due([$card], $now);
});
$config->setMaxLen(4096);
