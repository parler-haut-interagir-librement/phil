<?php

declare(strict_types=1);

/*
 * The codec on stored lines nobody wrote. The input gives a line or is refused with InvalidEncoding; a line it gives
 * encodes to the same JSON twice, its waiting tickets are estimated, reminded and called without throwing, and a step
 * back leaves a line that decodes.
 *
 * Run by `phil-dev fuzz`, which sets PHIL_DEV_AUTOLOAD and gives this file the fuzzer's `$config`.
 */

use Phil\VirtualQueue\Exception\InvalidEncoding;
use Phil\VirtualQueue\Exception\InvalidTransition;
use Phil\VirtualQueue\LineCodec;
use Phil\VirtualQueue\TicketStatus;

$autoload = getenv('PHIL_DEV_AUTOLOAD');

if (!is_string($autoload)) {
    throw new RuntimeException('PHIL_DEV_AUTOLOAD names the autoloader: run this target through phil-dev fuzz.');
}

require $autoload;

$codec = new LineCodec();
$now = new DateTimeImmutable('@2000000000');

/** @var PhpFuzzer\Config $config */
$config->setTarget(static function (string $input) use ($codec, $now): void {
    try {
        $line = $codec->decode($input);
    } catch (InvalidEncoding) {
        return;
    }

    $json = $codec->encode($line);

    if ($codec->encode($codec->decode($json)) !== $json) {
        throw new LogicException('A decoded line does not encode to the same JSON twice.');
    }

    foreach ($line->withStatus(TicketStatus::Waiting) as $ticket) {
        if ($line->estimate($ticket->id, $now)->seconds < 0) {
            throw new LogicException('A wait is never negative.');
        }
    }

    foreach ($line->withStatus(TicketStatus::Waiting) as $ticket) {
        try {
            $line->stepBack($ticket->id, 2, $now);
        } catch (InvalidTransition) {
            continue;
        }

        $codec->decode($codec->encode($line));
    }

    $line->dueReminders($now);
    $line->expire($now);
    $line->callNext(3, $now, true);
});
$config->setMaxLen(16384);
