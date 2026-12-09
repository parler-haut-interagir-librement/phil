<?php

declare(strict_types=1);

/*
 * The MTA-STS policy on values nobody wrote, its mode on the first line, its max_age on the second, a pattern on each
 * line after: the policy is refused with `InvalidValue`, and nothing else, or written as a file of exactly its lines,
 * each a key the RFC names and a value within its bounds, that reads back to the same file.
 *
 * Run by `phil-dev fuzz`, which sets PHIL_DEV_AUTOLOAD and gives this file the fuzzer's `$config`.
 */

use Phil\WellKnownBundle\Domain\Exception\InvalidValue;
use Phil\WellKnownBundle\Domain\ValueObject\MtaStsPolicy;

$autoload = getenv('PHIL_DEV_AUTOLOAD');

if (!is_string($autoload)) {
    throw new RuntimeException('PHIL_DEV_AUTOLOAD names the autoloader: run this target through phil-dev fuzz.');
}

require $autoload;

/** @var PhpFuzzer\Config $config */
$config->setTarget(static function (string $input): void {
    $lines = explode("\n", $input);
    $mode = array_shift($lines);
    $maxAge = (int) (array_shift($lines) ?? '');

    try {
        $policy = new MtaStsPolicy($mode, $lines, $maxAge);
    } catch (InvalidValue) {
        return;
    }

    $file = $policy->toString();

    if (!str_ends_with($file, "\r\n") || 1 === preg_match('/\r(?!\n)|(?<!\r)\n/', $file)) {
        throw new LogicException('A policy file holds a line not ended by CRLF.');
    }

    $read = ['version' => [], 'mode' => [], 'mx' => [], 'max_age' => []];

    foreach (explode("\r\n", substr($file, 0, -2)) as $line) {
        if (1 !== preg_match('/^(version|mode|mx|max_age): ([!-~]{1,253})$/D', $line, $matches)) {
            throw new LogicException('A policy file holds a line that is not a key and a value.');
        }

        $read[$matches[1]][] = $matches[2];
    }

    if (['STSv1'] !== $read['version'] || [$policy->mode] !== $read['mode'] || $policy->mx !== $read['mx'] || [(string) $policy->maxAge] !== $read['max_age']) {
        throw new LogicException('A policy file does not hold the lines of its policy.');
    }

    if ($policy->maxAge < 0 || $policy->maxAge > MtaStsPolicy::MAX_AGE_LIMIT || ([] === $policy->mx && MtaStsPolicy::NONE !== $policy->mode)) {
        throw new LogicException('A policy holds a value beyond its bounds.');
    }

    if (array_any($policy->mx, static fn (string $pattern): bool => strtolower($pattern) !== $pattern || str_contains(substr($pattern, 1), '*'))) {
        throw new LogicException('A pattern is not in lowercase, or holds a wildcard after its first label.');
    }

    if (new MtaStsPolicy($read['mode'][0], $read['mx'], (int) $read['max_age'][0])->toString() !== $file) {
        throw new LogicException('A policy file does not read back to itself.');
    }
});
$config->setMaxLen(1024);
