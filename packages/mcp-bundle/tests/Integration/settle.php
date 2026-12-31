<?php

declare(strict_types=1);

/*
 * One call of the race of the integration tests, in its own process: it prints "ready", waits for the file named "go"
 * to appear in the directory given, makes the call that writes on the approvals kept there, and prints "ran" or the
 * reason it was refused.
 *
 *     php settle.php <directory> <locked|unlocked>
 */

use Phil\McpBundle\Domain\Exception\ToolCallRefused;
use Phil\McpBundle\Tests\Integration\ApprovalRaceTest;

$package = dirname(__DIR__, 2);
$autoload = array_find([$package.'/../../vendor/autoload.php', $package.'/vendor/autoload.php'], static fn (string $file): bool => is_file($file));

$arguments = $_SERVER['argv'] ?? [];

if (null === $autoload || !is_array($arguments) || 3 !== count($arguments)) {
    fwrite(\STDERR, "Usage: php settle.php <directory> <locked|unlocked>\n");

    exit(2);
}

require $autoload;

[, $directory, $mode] = array_map(static fn (mixed $argument): string => is_string($argument) ? $argument : '', $arguments);
$approvals = ApprovalRaceTest::approvals($directory, 'locked' === $mode);
echo ApprovalRaceTest::READY;

// The test removes its directory when it ends, whatever happened: a process left behind stops with it.
while (!is_file($directory.'/go')) {
    if (!is_dir($directory)) {
        exit(1);
    }

    usleep(500);
    clearstatcache();
}

try {
    ApprovalRaceTest::call($approvals);
    echo 'ran';
} catch (ToolCallRefused $toolCallRefused) {
    echo $toolCallRefused->refusal->value;
}
