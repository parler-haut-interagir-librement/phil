<?php

declare(strict_types=1);

/*
 * The wait read from a Retry-After nobody wrote, for a 429 or a 503, and the backoff it replaces: always a finite number
 * of seconds from 0, the backoff bounded by the longest delay, never an exception.
 *
 * Run by `phil-dev fuzz`, which sets PHIL_DEV_AUTOLOAD and gives this file the fuzzer's `$config`.
 */

use Phil\SafeHttp\Retries;

$autoload = getenv('PHIL_DEV_AUTOLOAD');

if (!is_string($autoload)) {
    throw new RuntimeException('PHIL_DEV_AUTOLOAD names the autoloader: run this target through phil-dev fuzz.');
}

require $autoload;

$retries = new Retries(2, 0.2, 2.0);
$now = new DateTimeImmutable('2026-12-10 12:00:00 UTC');

/** @var PhpFuzzer\Config $config */
$config->setTarget(static function (string $input) use ($retries, $now): void {
    $retry = strlen($input) % 3;
    $random = (crc32($input) % 1000) / 1000;

    foreach ([429, 503] as $status) {
        $wait = $retries->delay($retry, $random, $status, $input, $now);

        if (!is_finite($wait) || $wait < 0.0) {
            throw new LogicException(sprintf('A Retry-After of %d bytes gave a wait of %F seconds.', strlen($input), $wait));
        }
    }

    $backoff = $retries->delay($retry, $random, 502, $input, $now);

    if ($backoff < 0.0 || $backoff > 2.0) {
        throw new LogicException(sprintf('The backoff of a 502 was %F seconds.', $backoff));
    }
});
$config->setMaxLen(256);
