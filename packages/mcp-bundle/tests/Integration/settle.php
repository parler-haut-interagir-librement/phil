<?php

declare(strict_types=1);

/*
 * One call of the race of the integration tests, in its own process: it waits until the moment given, makes the call
 * that writes on the approvals kept in the directory given, and prints "ran" or the reason it was refused.
 *
 *     php settle.php <directory> <locked|unlocked> <moment as a Unix timestamp with microseconds>
 */

use Phil\McpBundle\Domain\Exception\ToolCallRefused;
use Phil\McpBundle\Tests\Integration\ApprovalRaceTest;

$package = dirname(__DIR__, 2);
$autoload = array_find([$package.'/../../vendor/autoload.php', $package.'/vendor/autoload.php'], static fn (string $file): bool => is_file($file));

$arguments = $_SERVER['argv'] ?? [];

if (null === $autoload || !is_array($arguments) || 4 !== count($arguments)) {
    fwrite(\STDERR, "Usage: php settle.php <directory> <locked|unlocked> <moment>\n");

    exit(2);
}

require $autoload;

[, $directory, $mode, $moment] = array_map(static fn (mixed $argument): string => is_string($argument) ? $argument : '', $arguments);
$approvals = ApprovalRaceTest::approvals($directory, 'locked' === $mode);
time_sleep_until((float) $moment);

try {
    ApprovalRaceTest::call($approvals);
    echo 'ran';
} catch (ToolCallRefused $toolCallRefused) {
    echo $toolCallRefused->refusal->value;
}
