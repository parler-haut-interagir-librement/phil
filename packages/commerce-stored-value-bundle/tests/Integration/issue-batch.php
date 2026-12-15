<?php

declare(strict_types=1);

/*
 * One request of the race of the integration tests, in its own process and on its own connection: it waits until the
 * moment given, issues a batch of three gift cards under the label, and prints how many it issued, or "refused".
 *
 *     php issue-batch.php <url> <label> <moment as a Unix timestamp with microseconds>
 */

use Phil\CommerceStoredValueBundle\Domain\Exception\StoredValueRefused;
use Phil\CommerceStoredValueBundle\Tests\Integration\Server;
use Phil\Money\Currency;
use Phil\Money\Money;

$package = dirname(__DIR__, 2);
$autoload = array_find([$package.'/../../vendor/autoload.php', $package.'/vendor/autoload.php'], static fn (string $file): bool => is_file($file));

$arguments = $_SERVER['argv'] ?? [];

if (null === $autoload || !is_array($arguments) || 4 !== count($arguments)) {
    fwrite(\STDERR, "Usage: php issue-batch.php <url> <label> <moment>\n");

    exit(2);
}

require $autoload;

[, $url, $label, $moment] = array_map(static fn (mixed $argument): string => is_string($argument) ? $argument : '', $arguments);
$batches = Server::connect($url)->batches();
$wait = (float) $moment - microtime(true);

if ($wait > 0) {
    usleep((int) ($wait * 1_000_000));
}

try {
    echo count($batches->issue($label, 3, Money::of(1_000, Currency::of('CAD')), new DateTimeImmutable('2026-11-20 10:05:00 UTC')));
} catch (StoredValueRefused) {
    echo 'refused';
}
